<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use DomainException;
use Automattic\WooCommerce\StoreApi\Utilities\OrderController;
use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use WC_Order;

/** Builds evidence from persisted Woo lines and server-owned catalogue terms. */
final class CourseCheckout
{
    private static ?int $initialUser = null;
    private static ?array $candidate = null;
    private static ?array $active = null;
    private static bool $readingDraft = false;
    private static bool $blockSubmit = false;
    private const MESSAGE = 'Please review this payment in My Account orders before trying again.';

    public static function register(): void
    {
        add_action('woocommerce_after_checkout_validation', [self::class, 'classicStart'], PHP_INT_MAX, 2);
        add_action('woocommerce_resume_order', [self::class, 'resumeGuard'], PHP_INT_MAX);
        add_action('woocommerce_checkout_order_processed', [self::class, 'classicProcessed'], PHP_INT_MAX, 3);
        add_action('woocommerce_store_api_checkout_update_customer_from_request', [self::class, 'blocksStart'], PHP_INT_MAX, 2);
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'blocksProcessed'], PHP_INT_MAX);
        add_action('woocommerce_before_pay_action', [self::class, 'beforePay'], PHP_INT_MAX);
        add_filter('woocommerce_my_account_my_orders_actions', [self::class, 'orderActions'], PHP_INT_MAX, 2);
        add_filter('woocommerce_available_payment_gateways', [self::class, 'availableGateways'], PHP_INT_MAX);
        add_filter('woocommerce_order_needs_payment', [self::class, 'protectDraft'], PHP_INT_MAX, 2);
        add_filter('rest_dispatch_request', [self::class, 'guardExistingOrder'], PHP_INT_MAX, 4);
        add_filter('rest_request_after_callbacks', [self::class, 'restComplete'], PHP_INT_MAX, 3);
    }

    private static function pendingOrder(int $id, bool $matchCart = false): bool
    {
        if ($id <= 0) {
            return false;
        }
        if ($matchCart) {
            $order = wc_get_order($id);
            if (!$order instanceof WC_Order || !$order->has_cart_hash(WC()->cart->get_cart_hash())) {
                return false;
            }
        }
        PaystackAttempt::require(OrderController::lock_order($id, 0));
        $order = wc_get_order($id);
        if (!$order instanceof WC_Order || !$order->has_status(['pending', 'failed'])
            || ($matchCart && !$order->has_cart_hash(WC()->cart->get_cart_hash()))) {
            return false;
        }
        $order->read_meta_data(true);
        $record = PaystackAttempt::read($order);
        return array_key_exists('course_lines', $record)
            || ($record === [] && ($order->get_meta('_paystack_txn_ref', true, 'edit') || $order->meta_exists('_paystack_txn_refs')));
    }

    private static function checkSession(): void
    {
        foreach (['order_awaiting_payment', 'store_api_draft_order'] as $key) {
            if (self::pendingOrder((int) (WC()->session?->get($key) ?? 0), true)) {
                throw new DomainException(self::MESSAGE);
            }
        }
    }

    public static function classicStart($data, $errors): void
    {
        if ($errors->has_errors()) {
            return;
        }
        try {
            self::checkSession();
            self::capturePurchaser();
        } catch (DomainException $e) {
            $errors->add('vgpc_course_checkout', self::MESSAGE);
        }
    }

    private static function capturePurchaser(): void
    {
        self::$initialUser = get_current_user_id();
        if (self::$initialUser === 0) {
            add_action('woocommerce_created_customer', [self::class, 'inlineCustomer']);
        }
    }

    public static function inlineCustomer(int $customerId): void
    {
        // Woo creates the account after checkout starts. Capture still checks the
        // authenticated user and the persisted order owner before issuance.
        if (self::$initialUser === 0 && $customerId > 0) {
            self::$initialUser = $customerId;
        }
    }

    public static function resumeGuard(int $id): void
    {
        if (self::pendingOrder($id)) {
            throw new DomainException(self::MESSAGE);
        }
    }

    private static function captureSubmitted(int $id): void
    {
        PaystackAttempt::require(self::$initialUser !== null && OrderController::lock_order($id, 0));
        $order = wc_get_order($id);
        PaystackAttempt::require($order instanceof WC_Order);
        $order->read_meta_data(true);
        $lines = self::captureLines($order, self::$initialUser, gmdate('Y-m-d\TH:i:s\Z'));
        if ($lines === []) {
            return;
        }
        PaystackAttempt::require(self::$initialUser === get_current_user_id());
        $order = PaystackAttempt::locked($id);
        PaystackAttempt::require(PaystackAttempt::read($order) === []);
        self::$candidate = ['snapshot' => PaystackAttempt::snapshot($order, '', ''), 'course_lines' => $lines, 'user' => self::$initialUser, 'previous' => []];
    }

    public static function classicProcessed(int $id, $data, $order): void
    {
        self::captureSubmitted($id);
    }

    public static function blocksStart($customer, $request): void
    {
        if ($request->get_method() !== 'POST' || strcasecmp($request->get_route(), '/wc/store/v1/checkout') !== 0) {
            return;
        }
        try {
            self::checkSession();
            self::$blockSubmit = true;
            self::capturePurchaser();
        } catch (DomainException $e) {
            throw new RouteException('vgpc_course_checkout', self::MESSAGE, 409);
        }
    }

    public static function blocksProcessed($order): void
    {
        if (!self::$blockSubmit) {
            return;
        }
        // Draft selection is complete. The gateway checks needs_payment() again
        // after saving its new reference, before the protected attempt exists.
        self::$readingDraft = false;
        try {
            self::captureSubmitted($order->get_id());
        } catch (\InvalidArgumentException|DomainException $e) {
            throw new RouteException('vgpc_course_checkout', self::MESSAGE, 409);
        }
    }

    public static function restComplete($response, $handler, $request)
    {
        self::$readingDraft = false;
        self::$blockSubmit = false;
        self::$initialUser = null;
        self::$candidate = null;
        self::$active = null;
        return $response;
    }

    /** The gateway calls this immediately before vendor code and again before transport. */
    public static function authorize(WC_Order $order, string $merchant, string $domain, bool $recheck = false): ?array
    {
        $candidate = $recheck ? self::$active : self::$candidate;
        $record = PaystackAttempt::read($order);
        if ($record !== [] && !array_key_exists('course_lines', $record)) {
            return null;
        }
        $user = get_current_user_id();
        $fresh = self::prepare($order, $user, $merchant, $domain, gmdate('Y-m-d\TH:i:s\Z'));
        if ($fresh === null) {
            PaystackAttempt::require($candidate === null && !array_key_exists('course_lines', $record));
            return null;
        }
        PaystackAttempt::require($candidate !== null && $candidate['user'] === $user
            && $candidate['previous'] === $record
            && $candidate['snapshot'] === PaystackAttempt::snapshot($order, '', '')
            && array_keys($candidate['course_lines']) === array_keys($fresh['course_lines']));
        foreach ($fresh['course_lines'] as $id => $line) {
            CoursePurchaseProvenance::replaySubmitted($candidate['course_lines'][$id], $line);
        }
        $fresh['course_lines'] = $candidate['course_lines'];
        return $fresh;
    }

    public static function startIssuance(WC_Order $order, string $merchant, string $domain): ?array
    {
        PaystackAttempt::require(self::$active === null);
        $context = self::authorize($order, $merchant, $domain);
        if ($context !== null) {
            self::$active = self::$candidate;
            self::$candidate = null;
        }
        return $context;
    }

    /** Only this request's authenticated submission can hold a pre-issuance receipt. */
    public static function pendingReceiptEvidence(int $orderId): array
    {
        $pending = self::$active ?? self::$candidate;
        if ($pending === null || $pending['snapshot']['order'] !== $orderId || $pending['previous'] !== []) {
            return [];
        }
        return ['snapshot' => $pending['snapshot'], 'course_lines' => $pending['course_lines']];
    }

    public static function endIssuance(): void
    {
        self::$active = null;
    }

    private static function retry(WC_Order $order): array
    {
        $record = PaystackAttempt::read($order);
        PaystackAttempt::require(isset($record['course_lines']) && get_current_user_id() > 0
            && get_current_user_id() === $order->get_customer_id('edit')
            && $order->get_payment_method('edit') === 'paystack'
            && $order->has_status(['pending', 'failed']) && !$order->get_date_paid()
            && !$order->get_transaction_id() && $order->needs_payment());
        $ref = $order->get_meta('_paystack_txn_ref', true, 'edit');
        PaystackAttempt::require($ref === array_key_last($record['attempts'])
            && in_array($record['attempts'][$ref]['state'], ['declined', 'rejected'], true));
        $snapshot = $record['snapshot'];
        PaystackAttempt::require(PaystackAttempt::snapshot($order, $snapshot['merchant'], $snapshot['domain']) === $snapshot);
        $fresh = self::prepare($order, get_current_user_id(), $snapshot['merchant'], $snapshot['domain'], gmdate('Y-m-d\TH:i:s\Z'));
        PaystackAttempt::require($fresh !== null);
        return ['snapshot' => PaystackAttempt::snapshot($order, '', ''), 'previous' => $record,
            'course_lines' => $fresh['course_lines'], 'user' => get_current_user_id()];
    }

    public static function beforePay($order): void
    {
        try {
            $record = PaystackAttempt::read($order);
            if ($record !== [] && !array_key_exists('course_lines', $record)) {
                return;
            }
            if ($record === [] && !$order->get_meta('_paystack_txn_ref', true, 'edit')
                && !$order->meta_exists('_paystack_txn_refs')
                && self::captureLines($order, get_current_user_id(), gmdate('Y-m-d\TH:i:s\Z')) === []) {
                return;
            }
            PaystackAttempt::require(OrderController::lock_order($order->get_id(), 0));
            $order = wc_get_order($order->get_id());
            PaystackAttempt::require($order instanceof WC_Order);
            $order->read_meta_data(true);
            $record = PaystackAttempt::read($order);
            if ($record !== [] && !array_key_exists('course_lines', $record)) {
                return;
            }
            if ($record === [] && !$order->get_meta('_paystack_txn_ref', true, 'edit')
                && !$order->meta_exists('_paystack_txn_refs')
                && self::captureLines($order, get_current_user_id(), gmdate('Y-m-d\TH:i:s\Z')) === []) {
                return;
            }
            PaystackAttempt::require(($_POST['payment_method'] ?? '') === 'paystack');
            $order = PaystackAttempt::locked($order->get_id());
            self::$candidate = self::retry($order);
        } catch (\InvalidArgumentException|DomainException $e) {
            wc_add_notice(__(self::MESSAGE, 'voelgoed-platform-core'), 'error');
            wp_safe_redirect(wc_get_account_endpoint_url('orders'));
            exit;
        }
    }

    public static function orderActions(array $actions, $order): array
    {
        try {
            $record = PaystackAttempt::read($order);
            if ($record !== [] && !array_key_exists('course_lines', $record)) {
                return $actions;
            }
            if ($record === [] && !$order->get_meta('_paystack_txn_ref', true, 'edit') && !$order->meta_exists('_paystack_txn_refs')) {
                return $actions;
            }
            self::retry($order);
        } catch (\InvalidArgumentException|DomainException $e) {
            unset($actions['pay']);
        }
        return $actions;
    }

    public static function availableGateways(array $gateways): array
    {
        if (!is_wc_endpoint_url('order-pay')) {
            return $gateways;
        }
        $id = absint(get_query_var('order-pay'));
        $order = $id ? wc_get_order($id) : false;
        if (!$order instanceof WC_Order || !isset($_GET['key']) || !is_string($_GET['key'])
            || !hash_equals($order->get_order_key(), wp_unslash($_GET['key'])) || !current_user_can('pay_for_order', $id)) {
            return $gateways;
        }
        try {
            self::retry($order);
            return array_intersect_key($gateways, ['paystack' => true]);
        } catch (\InvalidArgumentException|DomainException $e) {
            return $gateways;
        }
    }

    // DraftOrderTrait tests pending/failed orders after loading the cart session and
    // locking the order. Even GET can resync its lines before checkout validation.
    public static function protectDraft($payable, $order)
    {
        if (self::$readingDraft && $payable && $order->get_id() === (int) WC()->session?->get('store_api_draft_order')) {
            try {
                if (self::pendingOrder($order->get_id(), true)) {
                    throw new DomainException(self::MESSAGE);
                }
            } catch (DomainException|\InvalidArgumentException $e) {
                throw new RouteException('vgpc_course_checkout', self::MESSAGE, 409);
            }
        }
        return $payable;
    }

    public static function guardExistingOrder($result, $request, $route, $handler)
    {
        $callback = $handler['callback'] ?? null;
        if ($result !== null || !is_array($callback) || ($callback[1] ?? null) !== 'get_response') {
            return $result;
        }
        if ($callback[0] instanceof \Automattic\WooCommerce\StoreApi\Routes\V1\Checkout
            && strcasecmp($request->get_route(), '/wc/store/v1/checkout') === 0) {
            self::$readingDraft = in_array($request->get_method(), ['GET', 'HEAD', 'PUT', 'PATCH', 'POST'], true);
            return $result;
        }
        if ($request->get_method() !== 'POST' || !preg_match('~^/wc/store/v1/checkout/[0-9]+$~iD', $request->get_route())
            || !($callback[0] instanceof \Automattic\WooCommerce\StoreApi\Routes\V1\CheckoutOrder)) {
            return $result;
        }
        try {
            $id = (int) $request['id'];
            PaystackAttempt::require(OrderController::lock_order($id, 0));
            $order = wc_get_order($id);
            PaystackAttempt::require($order instanceof WC_Order);
            $order->read_meta_data(true);
            $record = PaystackAttempt::read($order);
            if ($record !== [] && !array_key_exists('course_lines', $record)) {
                return $result;
            }
            if ($record !== [] || $order->get_meta('_paystack_txn_ref', true, 'edit') || $order->meta_exists('_paystack_txn_refs')
                || self::captureLines($order, get_current_user_id(), gmdate('Y-m-d\TH:i:s\Z')) !== []) {
                throw new DomainException(self::MESSAGE);
            }
            return $result;
        } catch (\InvalidArgumentException|DomainException $e) {
            return new \WP_Error('vgpc_course_checkout', self::MESSAGE, ['status' => 409]);
        }
    }
    /** Build a submission or retry context while holding the order lease. */
    public static function prepare(WC_Order $order, int $userId, string $merchant, string $domain, string $now): ?array
    {
        $previous = PaystackAttempt::read($order);
        // Existing historical records do not acquire new course authority from today's catalogue.
        if ($previous !== [] && !array_key_exists('course_lines', $previous)) {
            return null;
        }
        $lines = self::captureLines($order, $userId, $now);
        if ($previous !== []) {
            $frozen = $previous['course_lines'];
            PaystackAttempt::require(array_keys($lines) === array_keys($frozen));
            foreach ($lines as $id => $line) {
                CoursePurchaseProvenance::replaySubmitted($frozen[$id], $line);
            }
            $lines = $frozen;
        }
        if ($lines === []) {
            return null;
        }
        if (defined('VGPC_PAID_COURSE_FULFILMENT') && VGPC_PAID_COURSE_FULFILMENT === true) {
            CourseFulfilment::requireReady();
            foreach ($lines as $line) {
                PaystackAttempt::require(CourseLessonAccess::firstEligibleLesson($userId, $line['course_id'], checkout: true) !== null);
            }
        }
        return ['snapshot' => PaystackAttempt::snapshot($order, $merchant, $domain),
            'previous' => $previous, 'course_lines' => $lines];
    }

    /** @return array<int, array> */
    public static function captureLines(WC_Order $order, int $userId, string $now): array
    {
        $lines = [];
        foreach ($order->get_items() as $item) {
            $id = $item->get_id();
            $productId = $item->get_product_id('edit');
            $variationId = $item->get_variation_id('edit');
            $offering = CoursePurchaseProvenance::readOptionalOffering($productId, $variationId);
            if ($offering === null) {
                continue;
            }
            $total = (string) $item->get_total('edit');
            if ($id <= 0 || isset($lines[$id]) || $item->get_quantity('edit') <= 0
                || $userId <= 0 || $userId !== $order->get_customer_id('edit')
                || $order->get_payment_method('edit') !== 'paystack'
                || $order->get_currency('edit') !== 'ZAR'
                || !preg_match('/^[0-9]{1,15}(?:\.[0-9]+)?$/D', $total)
                || (float) wc_format_decimal($total, wc_get_price_decimals()) <= 0) {
                throw new DomainException('Course purchase requires a signed-in purchaser and a positive Paystack line.');
            }
            $lines[$id] = CoursePurchaseProvenance::capture($offering, $productId, $variationId, $userId, $now);
        }
        ksort($lines);
        return $lines;
    }
}
