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
    public static function requireSettledHistory(array $binding, int $current): void
    {
        $subscription = wcs_get_subscription($binding['subscription']);
        foreach ($subscription->get_related_orders('ids', 'renewal') as $id) {
            if ((int) $id === $current) {
                continue;
            }
            $previous = wc_get_order($id);
            PaystackAttempt::require($previous instanceof WC_Order);
            $history = PaystackAttempt::read($previous);
            $attempts = $history['attempts'] ?? [];
            PaystackAttempt::require(($attempts[array_key_last($attempts)]['state'] ?? null) === 'paid'
                && ($history['snapshot']['membership'] ?? null) === $binding && $previous->is_paid());
        }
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
