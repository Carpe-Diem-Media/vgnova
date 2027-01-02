<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use WC_Order;

/** A single new membership agreement. WCS owns dates, renewal orders and retries. */
final class PaystackMembership
{
    public static function enabled(): bool
    {
        return defined('VGPC_PAYSTACK_MEMBERSHIPS') && VGPC_PAYSTACK_MEMBERSHIPS === true
            && class_exists('WC_Subscriptions_Product') && function_exists('wcs_get_subscriptions_for_order')
            && function_exists('wcs_get_subscriptions_for_renewal_order');
    }

    /** Keep the protected renewal lines intact on Woo's authenticated order-pay form. */
    public static function orderPay(): void
    {
        global $wp;
        $id = (int) ($wp->query_vars['order-pay'] ?? 0);
        if (!$id || !self::enabled() || !class_exists(\WC_Subscriptions_Core_Plugin::class)) {
            return;
        }
        $order = wc_get_order($id);
        if (!$order instanceof WC_Order || !(PaystackAttempt::read($order)['snapshot']['membership']['renewal'] ?? false)) {
            return;
        }
        $handler = \WC_Subscriptions_Core_Plugin::instance()->get_cart_handler('WCS_Cart_Renewal');
        remove_action('template_redirect', [$handler, 'maybe_setup_cart'], 100);
        add_filter('woocommerce_available_payment_gateways', static fn($gateways) =>
            array_intersect_key($gateways, ['paystack' => true]), PHP_INT_MAX);
        add_action('woocommerce_pay_order_before_submit', static function () use ($order) {
            try {
                $action = self::consentAction($order);
                $snapshot = PaystackAttempt::read($order)['snapshot'];
                PaystackAttempt::require($snapshot === PaystackAttempt::snapshot($order, $snapshot['merchant'], 'test', true));
            } catch (\DomainException) {
                wc_print_notice(__('Payment requires review. Please contact the store.', 'voelgoed-platform-core'), 'error');
                return;
            }
            $binding = $snapshot['membership'];
            wp_nonce_field($action, 'vgpc_renewal_nonce', false);
            printf('<label><input type="checkbox" required name="vgpc_renewal_consent" value="yes"> %s</label>',
                esc_html(sprintf(__('Ek stem in dat die kaart waarmee ek nou betaal, my vorige kaart vervang. Gebruik dit vir toekomstige outomatiese betalings elke %1$s, slegs vir intekening #%2$d. Ek kan die intekening in My Voelgoed kanselleer.', 'voelgoed-platform-core'),
                    $binding['period'] === 'month' ? 'maand' : 'jaar', $binding['subscription'])));
        });
    }

    private static function consentAction(WC_Order $order): string
    {
        global $wp;
        $record = PaystackAttempt::read($order);
        $binding = $record['snapshot']['membership'] ?? [];
        $ref = array_key_last($record['attempts'] ?? []);
        PaystackAttempt::require(($binding['renewal'] ?? false) && $order->get_id() === (int) ($wp->query_vars['order-pay'] ?? 0)
            && get_current_user_id() === $order->get_customer_id() && $order->get_customer_id() > 0
            && $order->needs_payment() && in_array($record['attempts'][$ref]['state'], ['declined', 'rejected'], true));
        self::payable($binding);
        return 'vgpc-replace-card-' . $binding['subscription'] . '-' . $order->get_id() . '-' . $ref;
    }

    public static function requireConsent(WC_Order $order): void
    {
        $nonce = $_POST['vgpc_renewal_nonce'] ?? null;
        PaystackAttempt::require(($_POST['vgpc_renewal_consent'] ?? null) === 'yes'
            && is_string($nonce) && wp_verify_nonce($nonce, self::consentAction($order)) !== false);
    }

    public static function binding(WC_Order $order, array $snapshot): array
    {
        global $pmprowoo_product_levels;
        PaystackAttempt::require(self::enabled() && $snapshot['domain'] === 'test'
            && $snapshot['customer'] > 0 && count($snapshot['lines']) === 1);
        [$product, $variation, $quantity] = reset($snapshot['lines']);
        $level = (int) ($pmprowoo_product_levels[$product] ?? 0);
        PaystackAttempt::require($variation > 0 && $quantity === 1 && $level > 0);
        $parentProduct = wc_get_product($product);
        $option = wc_get_product($variation);
        PaystackAttempt::require($parentProduct && $option && $option->get_parent_id() === $product
            && (int) $parentProduct->get_meta('_membership_product_level') === $level
            && \WC_Subscriptions_Product::is_subscription($variation));
        $renewal = wcs_order_contains_renewal($order);
        PaystackAttempt::require($renewal !== wcs_order_contains_subscription($order)
            && !wcs_order_contains_resubscribe($order) && !wcs_order_contains_switch($order));
        $subscriptions = $renewal ? wcs_get_subscriptions_for_renewal_order($order)
            : wcs_get_subscriptions_for_order($order, ['order_type' => 'parent']);
        PaystackAttempt::require(count($subscriptions) === 1);
        $sub = reset($subscriptions);
        PaystackAttempt::require($sub instanceof \WC_Subscription && $sub->get_id() > 0
            && $sub->get_customer_id() === $snapshot['customer'] && $sub->get_payment_method() === 'paystack'
            && !$sub->is_manual() && $sub->get_currency() === 'ZAR'
            && in_array($sub->get_billing_period(), ['month', 'year'], true)
            && (int) $sub->get_billing_interval() === 1);
        $items = $sub->get_items();
        $line = reset($items);
        PaystackAttempt::require(count($items) === 1 && $line->get_product_id() === $product
            && $line->get_variation_id() === $variation && $line->get_quantity() === 1);
        $parent = $sub->get_parent_id();
        if ($renewal) {
            PaystackAttempt::require($parent > 0 && $parent !== $order->get_id()
                && (int) $sub->get_last_order('ids', 'renewal') === $order->get_id());
        } else {
            PaystackAttempt::require($parent === $order->get_id());
        }
        return ['subscription' => $sub->get_id(), 'parent' => $parent, 'renewal' => $renewal,
            'period' => $sub->get_billing_period(), 'level' => $level];
    }

    public static function payable(array $binding): void
    {
        $subscription = wcs_get_subscription($binding['subscription']);
        PaystackAttempt::require($subscription instanceof \WC_Subscription
            && $subscription->has_status($binding['renewal'] ? 'on-hold' : 'pending'));
    }

    /** A newer renewal must not bypass an unresolved charge for this agreement. */
    public static function mandateOrder(array $binding, int $current): int
    {
        $subscription = wcs_get_subscription($binding['subscription']);
        $replacement = 0;
        foreach ($subscription->get_related_orders('ids', 'renewal') as $id) {
            if ((int) $id === $current) {
                continue;
            }
            $previous = wc_get_order($id);
            PaystackAttempt::require($previous instanceof WC_Order);
            $history = PaystackAttempt::read($previous);
            $attempts = $history['attempts'] ?? [];
            $last = $attempts[array_key_last($attempts)] ?? [];
            PaystackAttempt::require(($last['state'] ?? null) === 'paid'
                && ($history['snapshot']['membership'] ?? null) === $binding && $previous->is_paid());
            // WCS also identifies the latest renewal by maximum order ID.
            if (isset($last['replacement_consent'])) {
                $replacement = max($replacement, (int) $id);
            }
        }
        return $replacement ?: $binding['parent'];
    }

    /** Re-read the original verified pair at renewal. Never store the reusable code in order metadata. */
    public static function authorization(array $data): array
    {
        $auth = $data['authorization'] ?? [];
        $email = $data['customer']['email'] ?? null;
        $code = $auth['authorization_code'] ?? null;
        PaystackAttempt::require(($auth['reusable'] ?? null) === true && ($auth['channel'] ?? null) === 'card'
            && is_string($code) && trim($code) !== '' && is_string($email) && is_email($email));
        return ['authorization_code' => $code, 'email' => $email];
    }

    public static function fingerprint(array $data): string
    {
        return hash_hmac('sha256', wp_json_encode(self::authorization($data)), wp_salt('auth'));
    }
}
