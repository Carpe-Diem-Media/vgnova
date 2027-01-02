<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use DomainException;

require_once __DIR__ . '/CourseCheckout.php';

/** Keep the vendor's Redirect, signed webhook, Verify request and Woo payment processing. */
final class PaystackGateway extends \WC_Gateway_Paystack
{
    private const INITIALIZE = 'https://api.paystack.co/transaction/initialize/';
    private const CHARGE = 'https://api.paystack.co/transaction/charge_authorization';
    private const VERIFY = 'https://api.paystack.co/transaction/verify/';

    public function __construct()
    {
        parent::__construct();
        $this->supports = ['products', 'refunds'];
        $this->saved_cards = false;
        if ($this->testmode && PaystackMembership::enabled()) {
            $this->supports[] = 'subscriptions';
            $this->supports[] = 'subscription_date_changes';
            $this->supports[] = 'subscription_cancellation';
            $this->supports[] = 'subscription_suspension';
            $this->supports[] = 'subscription_reactivation';
            // Multiple gateway instances must not turn one admin retry into consecutive declines.
            static $registered = false;
            if (!$registered) {
                add_action('woocommerce_scheduled_subscription_payment_paystack', [$this, 'renew'], 10, 2);
                $registered = true;
            }
        }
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
            PaystackAttempt::require($this->is_available());
            $membership = $this->order_contains_subscription($order_id);
            [$merchant, $domain] = $this->context();
            $order = PaystackAttempt::locked((int) $order_id);
            PaystackAttempt::canIssue($order, $merchant, $domain, $membership);
            if ($membership) {
                PaystackAttempt::require(get_current_user_id() === $order->get_customer_id());
                if (wcs_order_contains_renewal($order)) {
                    PaystackMembership::requireConsent($order);
                    PaystackMembership::mandateOrder(PaystackAttempt::read($order)['snapshot']['membership'], $order->get_id());
                }
            }
            $candidate = CourseCheckout::startIssuance($order, $merchant, $domain);
            return $this->guard((int) $order_id, fn() => parent::process_redirect_payment_option($order_id), $candidate, $membership);
        } catch (DomainException|\InvalidArgumentException) {
            wc_add_notice(__('Payment requires review. Please contact the store before trying again.', 'voelgoed-platform-core'), 'error');
            return ['result' => 'failure'];
        } finally {
            CourseCheckout::endIssuance();
        }
    }

    protected function get_gateway_payment_channels($order)
    {
        return $this->order_contains_subscription($order) ? ['card'] : parent::get_gateway_payment_channels($order);
    }

    /** Repeated WCS dispatch while unresolved can only Verify the same renewal. */
    public function renew($amount, $renewal): void
    {
        try {
            PaystackAttempt::require($this->is_available() && PaystackMembership::enabled() && $this->testmode
                && $renewal instanceof \WC_Order);
            [$merchant, $domain] = $this->context();
            $id = $renewal->get_id();
            $order = PaystackAttempt::locked($id);
            $snapshot = PaystackAttempt::snapshot($order, $merchant, $domain, true);
            $binding = $snapshot['membership'];
            PaystackAttempt::require($binding['renewal'] && $snapshot['amount'] === PaystackAttempt::cents((string) $amount)
                && $order->needs_payment());
            PaystackMembership::payable($binding);
            $record = PaystackAttempt::read($order);
            $ref = array_key_last($record['attempts'] ?? []);
            $state = $record['attempts'][$ref]['state'] ?? null;
            if ($state !== 'issued') {
                // The native admin retry dispatches the still-failed renewal synchronously.
                $status = $state === 'declined' && doing_action('woocommerce_order_action_wcs_retry_renewal_payment')
                    ? 'failed' : 'pending';
                PaystackAttempt::require($order->has_status($status));
                PaystackAttempt::canIssue($order, $merchant, $domain, true);
                $authorization = $this->renewalAuthorization($snapshot);
                $order = PaystackAttempt::locked($id);
                PaystackAttempt::canIssue($order, $merchant, $domain, true);
                PaystackAttempt::require($order->has_status($status)
                    && $snapshot === PaystackAttempt::snapshot($order, $merchant, $domain, true));
                $ref = $id . '_' . random_int(100000000000000, 999999999999999);
                $this->save_txn_ref($order, $ref);
                $order->save_meta_data();
                $body = $authorization + ['reference' => $ref, 'amount' => $snapshot['amount'], 'currency' => 'ZAR'];
                $order = PaystackAttempt::locked($id);
                PaystackAttempt::require($snapshot === PaystackAttempt::snapshot($order, $merchant, $domain, true));
                PaystackAttempt::issue($order, $merchant, $domain, $body, membership: true);
                // Never use the charge response to authorize effects, including failure.
                $this->request(self::CHARGE, $body);
            }
            $this->guard(null, function () use ($id, $ref) {
                $response = $this->request(self::VERIFY . $ref);
                PaystackAttempt::require(!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200);
                PaystackAttempt::locked($id)->payment_complete($ref);
            });
        } catch (DomainException|\InvalidArgumentException) {
            // An unresolved attempt retains its reference. Only an exact Verify decline marks it failed.
            return;
        }
    }

    private function renewalAuthorization(array $snapshot): array
    {
        $expected = $snapshot['membership'];
        $expected['renewal'] = false;
        $parent = PaystackAttempt::locked($expected['parent']);
        $signup = PaystackAttempt::read($parent);
        $original = $signup['snapshot'] ?? [];
        $ref = $parent->get_transaction_id();
        PaystackAttempt::require(($original['membership'] ?? null) === $expected
            && $original['customer'] === $snapshot['customer']
            && array_values($original['lines'])[0][1] === array_values($snapshot['lines'])[0][1]
            && ($signup['attempts'][$ref]['state'] ?? null) === 'paid'
            && $parent->is_paid() && !$parent->get_refunds()
            && preg_match('/^[1-9][0-9]*_[0-9]+$/D', $ref) === 1);
        $sourceId = PaystackMembership::mandateOrder($snapshot['membership'], $snapshot['order']);
        if ($sourceId !== $parent->get_id()) {
            $source = PaystackAttempt::locked($sourceId);
            $record = PaystackAttempt::read($source);
            $ref = $source->get_transaction_id();
            $attempt = $record['attempts'][$ref] ?? [];
            PaystackAttempt::require($ref === array_key_last($record['attempts'])
                && $ref === $source->get_meta('_paystack_txn_ref') && !$source->get_refunds()
                && ($attempt['replacement_consent'] ?? null) === $snapshot['customer']
                && ($attempt['state'] ?? null) === 'paid' && $source->is_paid()
                && $record['snapshot'] === PaystackAttempt::persistedSnapshot($source, $snapshot['merchant'], $snapshot['domain'])
                    + ['membership' => $snapshot['membership']]
                && $source->get_customer_id() === $snapshot['customer']);
        }
        $response = $this->request(self::VERIFY . $ref);
        PaystackAttempt::require(!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        PaystackAttempt::require(($body['status'] ?? null) === true && is_array($body['data'] ?? null));
        if (isset($attempt)) {
            // A paid replacement is historical, so the current-renewal confirmation guard cannot apply.
            $data = $body['data'];
            PaystackAttempt::require(($data['status'] ?? null) === 'success' && ($data['reference'] ?? null) === $ref
                && ($data['id'] ?? null) === $attempt['transaction'] && ($data['domain'] ?? null) === $snapshot['domain']
                && ($data['currency'] ?? null) === $snapshot['currency'] && ($data['amount'] ?? null) === $record['snapshot']['amount']
                && PaystackMembership::fingerprint($data) === $attempt['authorization_hash']);
            return PaystackMembership::authorization($data);
        }
        try {
            PaystackAttempt::confirm($ref, $snapshot['merchant'], $snapshot['domain'], $body['data']);
        } catch (DuplicateConfirmation $paid) {
            return PaystackMembership::authorization($body['data']);
        }
        throw new DomainException('Expected a settled signup.');
    }

    private function request(string $url, ?array $body = null): mixed
    {
        $args = ['headers' => ['Authorization' => 'Bearer ' . $this->secret_key, 'Content-Type' => 'application/json'],
            'redirection' => 0, 'sslverify' => true, 'timeout' => 60, 'method' => $body ? 'POST' : 'GET'];
        if ($body) {
            $args['body'] = wp_json_encode($body);
        }
        $before = static function ($pre, $actual, $target) use ($args, $url) {
            PaystackAttempt::require($pre === false && $target === $url);
            foreach ($args as $key => $value) {
                PaystackAttempt::require(($actual[$key] ?? null) === $value);
            }
            return false;
        };
        add_filter('pre_http_request', $before, PHP_INT_MAX, 3);
        try {
            return $body ? wp_remote_post($url, $args) : wp_remote_get($url, $args);
        } finally {
            remove_filter('pre_http_request', $before, PHP_INT_MAX);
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
    private function guard(?int $issueOrder, callable $native, ?array $candidate = null, bool $membership = false): mixed
    {
        [$merchant, $domain] = $this->context();
        $expected = null;
        $issued = null;
        $before = function ($pre, $args, $url) use ($issueOrder, $merchant, $domain, $candidate, $membership, &$expected, &$issued) {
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
                PaystackAttempt::require($membership === $this->order_contains_subscription($order)
                    && (!$membership || get_current_user_id() === $order->get_customer_id()));
                PaystackAttempt::issue($order, $merchant, $domain, $body, $candidate, $membership,
                    $membership && wcs_order_contains_renewal($order));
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
                $record = PaystackAttempt::read(PaystackAttempt::locked((int) $ref));
                PaystackAttempt::require($this->order_contains_subscription((int) $ref) === isset($record['snapshot']['membership']));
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
