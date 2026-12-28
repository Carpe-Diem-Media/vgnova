<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use DomainException;

require_once __DIR__ . '/CourseCheckout.php';

/** Keep the vendor's Redirect, signed webhook, Verify request and Woo payment processing. */
final class PaystackGateway extends \WC_Gateway_Paystack
{
    private const INITIALIZE = 'https://api.paystack.co/transaction/initialize/';
    private const VERIFY = 'https://api.paystack.co/transaction/verify/';

    public function __construct()
    {
        parent::__construct();
        $this->supports = ['products', 'refunds'];
        $this->saved_cards = false;
        remove_action('woocommerce_receipt_' . $this->id, [$this, 'receipt_page']);
    }

    public function process_token_payment($token, $order_id) { return false; }
    public function save_card_details($paystack_response, $user_id, $order_id) {}
    public function save_subscription_payment_token($order_id, $paystack_response) {}

    public function is_available()
    {
        return parent::is_available() && get_woocommerce_currency() === 'ZAR'
            && $this->payment_page === 'redirect' && !$this->split_payment;
    }

    // Never issue a second, unbound inline or saved-card payment for a governed order.
    public function payment_scripts() {}

    public function process_payment($order_id)
    {
        if (!empty($_POST['wc-paystack-new-payment-method'])
            || !in_array($_POST['wc-paystack-payment-token'] ?? 'new', ['', 'new'], true)) {
            return ['result' => 'failure'];
        }
        return $this->process_redirect_payment_option($order_id);
    }

    private function context(): array
    {
        $domain = $this->testmode ? 'test' : 'live';
        PaystackAttempt::require($this->id === 'paystack' && $this->payment_page === 'redirect' && !$this->split_payment
            && str_starts_with($this->secret_key, 'sk_' . $domain . '_')
            && str_starts_with($this->public_key, 'pk_' . $domain . '_'));
        // A credential change requires reconciliation. Never persist the credentials.
        return [hash_hmac('sha256', $this->public_key . "\0" . $this->secret_key, wp_salt('auth')), $domain];
    }

    public function process_redirect_payment_option($order_id)
    {
        try {
            PaystackAttempt::require($this->is_available() && !$this->order_contains_subscription($order_id));
            [$merchant, $domain] = $this->context();
            $order = PaystackAttempt::locked((int) $order_id);
            PaystackAttempt::canIssue($order, $merchant, $domain);
            $candidate = CourseCheckout::startIssuance($order, $merchant, $domain);
            return $this->guard((int) $order_id, fn() => parent::process_redirect_payment_option($order_id), $candidate);
        } catch (DomainException|\InvalidArgumentException) {
            wc_add_notice(__('Payment requires review. Please contact the store before trying again.', 'voelgoed-platform-core'), 'error');
            return ['result' => 'failure'];
        } finally {
            CourseCheckout::endIssuance();
        }
    }

    public function verify_paystack_transaction()
    {
        $this->confirmation(fn() => parent::verify_paystack_transaction(), true);
    }

    public function process_webhooks()
    {
        $this->confirmation(fn() => parent::process_webhooks(), false);
    }

    private function confirmation(callable $native, bool $browser): void
    {
        try {
            $this->guard(null, $native);
        } catch (DuplicateConfirmation $duplicate) {
            if ($browser) {
                $order = $duplicate->order;
                if (WC()->session?->get('vgpc_paystack_return') !== $order->get_transaction_id()
                    && !current_user_can('view_order', $order->get_id())) {
                    wp_die('Order access required.', '', ['response' => 403]);
                }
                wp_safe_redirect($this->get_return_url($order));
            } else {
                status_header(200);
            }
            exit;
        } catch (DomainException) {
            wp_die('Payment requires reconciliation.', '', ['response' => 409]);
        }
    }

    /** Filters are scoped to this invocation and the vendor's two exact HTTP operations. */
    private function guard(?int $issueOrder, callable $native, ?array $candidate = null): mixed
    {
        [$merchant, $domain] = $this->context();
        $expected = null;
        $issued = null;
        $before = function ($pre, $args, $url) use ($issueOrder, $merchant, $domain, $candidate, &$expected, &$issued) {
            if (!str_starts_with($url, 'https://api.paystack.co/transaction/')) {
                return $pre;
            }
            PaystackAttempt::require($pre === false && $expected === null && $args['sslverify'] === true
                && ($args['headers']['Authorization'] ?? null) === 'Bearer ' . $this->secret_key);
            if ($issueOrder !== null) {
                PaystackAttempt::require($url === self::INITIALIZE && $args['method'] === 'POST');
                $body = json_decode($args['body'], true);
                PaystackAttempt::require(is_array($body) && ($body['callback_url'] ?? null) === WC()->api_request_url('WC_Gateway_Paystack'));
                $order = PaystackAttempt::locked($issueOrder);
                PaystackAttempt::require(CourseCheckout::authorize($order, $merchant, $domain, true) === $candidate);
                PaystackAttempt::issue($order, $merchant, $domain, $body, $candidate);
                $issued = $body['reference'];
            } else {
                PaystackAttempt::require($args['method'] === 'GET' && str_starts_with($url, self::VERIFY)
                    && preg_match('/^[1-9][0-9]*_[0-9]+$/D', substr($url, strlen(self::VERIFY))) === 1);
            }
            $expected = $url;
            return false;
        };
        $after = function ($response, $args, $url) use ($issueOrder, $merchant, $domain, &$expected, &$issued) {
            if ($url !== $expected) {
                return $response;
            }
            $body = json_decode(wp_remote_retrieve_body($response), true);
            $code = wp_remote_retrieve_response_code($response);
            if ($issueOrder !== null && $code === 400 && ($body['status'] ?? null) === false
                && ($body['type'] ?? null) === 'validation_error' && !isset($body['data'])
                && in_array($body['code'] ?? null, ['invalid_email', 'invalid_params'], true)) {
                PaystackAttempt::rejected($issued, $body['code']);
                throw new DomainException('Initialization rejected.');
            }
            PaystackAttempt::require($code === 200
                && ($body['status'] ?? null) === true && is_array($body['data'] ?? null));
            if ($issueOrder !== null) {
                $order = PaystackAttempt::locked($issueOrder);
                PaystackAttempt::require(($body['data']['reference'] ?? null) === $issued
                    && $issued === $order->get_meta('_paystack_txn_ref', true, 'edit')
                    && preg_match('~^https://checkout\.paystack\.com/[a-zA-Z0-9_-]+$~D', $body['data']['authorization_url'] ?? '') === 1);
                WC()->session?->set('vgpc_paystack_return', $issued);
            } else {
                $ref = substr($url, strlen(self::VERIFY));
                PaystackAttempt::require(!$this->order_contains_subscription((int) $ref));
                PaystackAttempt::confirm($ref, $merchant, $domain, $body['data']);
            }
            return $response;
        };
        $complete = static function ($id, $ref) use (&$expected): void {
            if (is_string($ref) && $expected === self::VERIFY . $ref && (int) $ref === $id) {
                PaystackAttempt::paid($id, $ref);
            }
        };
        // WP_Error bypasses http_response. Do not let the native handler treat it as a decline.
        $failed = static function ($response, $context, $class, $args, $url) use (&$expected): void {
            if ($expected === $url && is_wp_error($response)) {
                throw new DomainException('Transport unavailable.');
            }
        };
        $transport = static function ($args, $url) {
            if (str_starts_with($url, 'https://api.paystack.co/transaction/')) {
                $args['redirection'] = 0;
            }
            return $args;
        };
        add_action('http_api_debug', $failed, PHP_INT_MAX, 5);
        add_filter('http_request_args', $transport, PHP_INT_MAX, 2);
        add_filter('pre_http_request', $before, PHP_INT_MAX, 3);
        add_filter('http_response', $after, PHP_INT_MAX, 3);
        add_action('woocommerce_payment_complete', $complete, PHP_INT_MAX, 2);
        try {
            return $native();
        } finally {
            PaystackAttempt::releaseClaim();
            remove_action('http_api_debug', $failed, PHP_INT_MAX);
            remove_filter('http_request_args', $transport, PHP_INT_MAX);
            remove_filter('pre_http_request', $before, PHP_INT_MAX);
            remove_filter('http_response', $after, PHP_INT_MAX);
            remove_action('woocommerce_payment_complete', $complete, PHP_INT_MAX);
        }
    }
}
