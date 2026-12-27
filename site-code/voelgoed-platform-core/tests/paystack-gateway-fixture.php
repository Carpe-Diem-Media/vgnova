<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Plugin;

// The optional plugin path exercises the installed vendor code with the same offline transport.
define('ABSPATH', __DIR__ . '/');
define('WC_PAYSTACK_VERSION', '5.9.0');
function wc_get_price_decimals() { return 2; }
function wc_format_decimal($value, $precision) { return number_format((float) $value, $precision, '.', ''); }
function get_woocommerce_currency() { return 'ZAR'; }
function get_current_user_id() { return $GLOBALS['fixture_user'] ?? 0; }
function wc_get_product($id) { return new class($id) {
    public function __construct(private int $id) {}
    public function get_id() { return $this->id; }
    public function get_type() { return 'simple'; }
    public function get_meta($key, $single, $context) {
        $value = match ($key) {
            '_masteriyo_course_id' => '56',
            '_vgpc_course_terms_v1' => ['revision' => $GLOBALS['fixture_revision'] ?? 'rev-1', 'duration_seconds' => 3600],
            default => null,
        };
        return !empty($GLOBALS['fixture_course']) && $value !== null ? [(object) ['value' => $value]] : [];
    }
}; }
$wpdb = new class {
    public string $postmeta = 'postmeta';
    public string $last_error = '';
    private array $args = [];
    public function prepare($sql, ...$args) { $this->args = $args; return $sql; }
    public function get_col($sql) {
        if (empty($GLOBALS['fixture_course'])) { return []; }
        return match ($this->args) {
            [42, '_masteriyo_course_id'] => ['56'],
            [42, '_vgpc_course_terms_v1'] => [serialize(['revision' => $GLOBALS['fixture_revision'] ?? 'rev-1', 'duration_seconds' => 3600])],
            [56, '_wc_product_id'] => ['42'],
            default => [],
        };
    }
};
function get_post_type($id) { return $id === 56 ? 'mto-course' : false; }
function get_post_stati() { return ['publish']; }
function get_posts($args) { return [56]; }
function maybe_unserialize($value) { return str_starts_with($value, 'a:') ? unserialize($value, ['allowed_classes' => false]) : $value; }
#[AllowDynamicProperties]
class WC_Payment_Gateway_CC
{
    public $id = 'paystack';
    public $enabled = 'yes';
    public function init_settings() {}
    public function get_option($key) {
        return ['payment_page' => 'redirect', 'enabled' => 'yes', 'saved_cards' => 'yes', 'testmode' => 'yes',
            'test_public_key' => 'pk_test_' . 'fixture', 'test_secret_key' => 'sk_test_' . 'fixture'][$key] ?? '';
    }
    public function get_return_url($order) { return '/receipt'; }
}
if (isset($argv[1])) {
    $base = realpath($argv[1]);
    check($base && str_contains(file_get_contents($base . '/woo-paystack.php'), "define( 'WC_PAYSTACK_VERSION', '5.9.0' )"), 'Expected Woo Paystack 5.9.0');
    require $base . '/includes/class-wc-gateway-paystack.php';
    require $base . '/includes/class-wc-gateway-paystack-subscriptions.php';
} else {
    // CI has no vendor installation. Model only the HTTP seam and the first irreversible call.
    class WC_Gateway_Paystack extends WC_Payment_Gateway_CC
    {
        public $testmode, $payment_page, $split_payment, $public_key, $secret_key;
        public function __construct() {
            add_action('woocommerce_receipt_paystack', [$this, 'receipt_page']);
        }
        public function is_available() { return true; }
        public function order_contains_subscription($id) { return false; }
        public function process_redirect_payment_option($id) {
            $ref = $id . '_' . ($GLOBALS['fixture_reference'] ?? '100');
            wc_get_order($id)->update_meta_data('_paystack_txn_ref', $ref);
            wp_remote_post('https://api.paystack.co/transaction/initialize/', [
                'headers' => ['Authorization' => 'Bearer ' . $this->secret_key],
                'body' => json_encode(['reference' => $ref, 'amount' => 5000, 'currency' => 'ZAR', 'callback_url' => WC()->api_request_url('WC_Gateway_Paystack')]),
            ]);
            return ['result' => 'success'];
        }
        public function verify_paystack_transaction() { $this->verifyFixture(); }
        private function verifyFixture() {
            $response = wp_remote_get('https://api.paystack.co/transaction/verify/' . $_REQUEST['reference'], [
                'headers' => ['Authorization' => 'Bearer ' . $this->secret_key],
            ]);
            wc_get_order(123)->payment_complete(json_decode($response['body'])->data->reference);
            wp_safe_redirect('/receipt');
        }
        public function process_webhooks() { $this->verifyFixture(); }
    }
}

final class EndOfRequest extends RuntimeException {}
function add_filter($name, $callback, ...$args) { $GLOBALS['filters'][$name][] = $callback; }
function remove_filter($name, $callback, ...$args) {
    $index = array_search($callback, $GLOBALS['filters'][$name], true);
    unset($GLOBALS['filters'][$name][$index]);
}
function add_action(...$args) { add_filter(...$args); }
function remove_action(...$args) { remove_filter(...$args); }
function apply_filters($name, $value, ...$args) {
    foreach ($GLOBALS['filters'][$name] ?? [] as $fn) {
        $value = $fn($value, ...$args);
    }
    return $value;
}
function do_action($name, ...$args) { foreach ($GLOBALS['filters'][$name] ?? [] as $fn) { $fn(...$args); } }
function wp_salt($key) { return 'offline'; }
function wp_die(...$args) { throw new EndOfRequest('blocked'); }
function status_header($code) { throw new EndOfRequest('duplicate'); }
function wp_safe_redirect($url) { check(in_array($url, ['/receipt', '/orders'], true), 'Redirect target'); throw new EndOfRequest('redirect'); }
function wc_get_account_endpoint_url($endpoint) { return '/orders'; }
function current_user_can(...$args) { return false; }
function WC() { static $wc; return $wc ??= new class {
    public $session;
    private array $data = [];
    public function set($key, $value) { $this->data[$key] = $value; }
    public function get($key) { return $this->data[$key] ?? null; }
    public $cart;
    public function __construct() { $this->session = $this->cart = $this; }
    public function empty_cart() {}
    public function api_request_url($name) { return 'https://example.invalid/' . $name; }
}; }
function wc_get_cart_url() { return site_url(); }
function site_url() { return 'https://example.invalid/'; }
function esc_url($value) { return $value; }
function wp_json_encode($value) { return json_encode($value); }
function wp_unslash($value) { return $value; }
function sanitize_text_field($value) { return $value; }
function absint($n) { return abs((int) $n); }
function get_option($key) { return []; }
function get_woocommerce_currency_symbol($code) { return $code; }
function __($value, ...$args) { return $value; }
function wc_add_notice(...$args) {}
function is_wp_error($value) { return false; }
function wp_remote_retrieve_response_code($response) { return $response['code']; }
function wp_remote_retrieve_body($response) { return $response['body']; }
function wp_remote_get($url, $args) { return fixture_transport('GET', $url, $args); }
function wp_remote_post($url, $args) { return fixture_transport('POST', $url, $args); }
function fixture_transport($method, $url, $args) {
    $GLOBALS['fixture_transport_calls'] = ($GLOBALS['fixture_transport_calls'] ?? 0) + 1;
    $args = apply_filters('http_request_args', $args + ['method' => $method, 'sslverify' => true], $url);
    $pre = apply_filters('pre_http_request', $GLOBALS['pre'] ?? false, $args, $url);
    if ($method === 'POST' && !empty($GLOBALS['expect_course'])) {
        check(isset($GLOBALS['order']->meta['_vgpc_paystack_v1']['course_lines'][51]), 'Course evidence must be durable before transport');
    }
    check($pre === false && $args['redirection'] === 0, 'Unexpected transport');
    $data = $method === 'GET' ? $GLOBALS['evidence'] : [
        'reference' => json_decode($args['body'], true)['reference'],
        'authorization_url' => 'https://checkout.paystack.com/fixture',
    ];
    if ($method === 'POST' && isset($GLOBALS['initError'])) {
        return apply_filters('http_response', ['code' => 400, 'body' => json_encode($GLOBALS['initError'])], $args, $url);
    }
    $response = ['code' => $GLOBALS['code'] ?? 200, 'body' => json_encode(['status' => true, 'data' => $data])];
    return apply_filters('http_response', $response, $args, $url);
}

$methods = Plugin::guard_paystack(['other', 'WC_Gateway_Paystack_Subscriptions']);
check($methods[0] === 'other' && $methods[1] === Voelgoed\PlatformCore\Commerce\PaystackGateway::class, 'Registration');
$gateway = new $methods[1]();
Voelgoed\PlatformCore\Commerce\CourseCheckout::register();
$registered = array_filter($filters);
check($gateway->supports === ['products', 'refunds'] && !$gateway->saved_cards
    && !isset($registered['woocommerce_receipt_paystack']) && !method_exists($gateway, 'scheduled_subscription_payment')
    && $gateway->process_token_payment('unused', 123) === false, 'One-off constructor');
$gateway->testmode = true;
$gateway->payment_page = 'redirect';
$gateway->split_payment = false;
$gateway->public_key = 'pk_test_' . 'fixture';
$gateway->secret_key = 'sk_test_' . 'fixture';
foreach (['wc-paystack-new-payment-method', 'wc-paystack-payment-token'] as $field) {
    $_POST[$field] = '1';
    check($gateway->process_payment(123)['result'] === 'failure', 'Saved payment path');
    unset($_POST[$field]);
}
$order = new WC_Order();
$order->customer = 78;
$fixture_user = 78;
$fixture_course = true;
$calls = $GLOBALS['fixture_transport_calls'] ?? 0;
check($gateway->process_payment(123)['result'] === 'failure' && !$order->meta, 'Direct issuance cannot mint course evidence');
check(($GLOBALS['fixture_transport_calls'] ?? 0) === $calls, 'Direct refusal did not call provider');
$errors = new class { public function has_errors() { return false; } public function add(...$args) { throw new RuntimeException('Unexpected validation refusal'); } };
do_action('woocommerce_after_checkout_validation', [], $errors);
do_action('woocommerce_checkout_order_processed', 123, [], $order);
$expect_course = true;
check($gateway->process_payment(123)['result'] === 'success', 'Classic submitted course initialization');
foreach (['order_awaiting_payment', 'store_api_draft_order'] as $pointer) {
    WC()->session->set($pointer, 123);
    $blocked = new class { public bool $blocked = false; public function has_errors() { return false; } public function add(...$args) { $this->blocked = true; } };
    do_action('woocommerce_after_checkout_validation', [], $blocked);
    check($blocked->blocked, 'Frozen session order must stop checkout');
    WC()->session->set($pointer, null);
}
try { do_action('woocommerce_resume_order', 123); throw new RuntimeException('Frozen resume allowed'); } catch (DomainException) {}
unset($expect_course, $fixture_course);
Voelgoed\PlatformCore\Commerce\CourseCheckout::restComplete(null, null, null);
class FixtureRouteException extends Exception { public function __construct(public string $errorCode, string $message, int $status) { parent::__construct($message, $status); } }
class_alias(FixtureRouteException::class, 'Automattic\WooCommerce\StoreApi\Exceptions\RouteException');
class FixtureRequest implements ArrayAccess {
    public function __construct(private string $method, private string $route, private int $id = 123) {}
    public function get_method() { return $this->method; }
    public function get_route() { return $this->route; }
    public function offsetExists(mixed $offset): bool { return $offset === 'id'; }
    public function offsetGet(mixed $offset): mixed { return $this->id; }
    public function offsetSet(mixed $offset, mixed $value): void { throw new LogicException(); }
    public function offsetUnset(mixed $offset): void { throw new LogicException(); }
}
class FixtureCheckoutOrder { public function get_response() {} }
class_alias(FixtureCheckoutOrder::class, 'Automattic\WooCommerce\StoreApi\Routes\V1\CheckoutOrder');
class WP_Error { public function __construct(public string $code, public string $message, public array $data) {} }
$order = new WC_Order();
$order->customer = 78;
$fixture_course = true;
foreach (['GET', 'PATCH'] as $method) {
    do_action('woocommerce_store_api_checkout_update_customer_from_request', null, new FixtureRequest($method, '/wc/store/v1/checkout'));
    do_action('woocommerce_store_api_checkout_order_processed', $order);
    check($gateway->process_payment(123)['result'] === 'failure' && !$order->meta, 'Draft request cannot mint evidence');
}
$request = new FixtureRequest('POST', '/wc/store/v1/CHECKOUT');
do_action('woocommerce_store_api_checkout_update_customer_from_request', null, $request);
do_action('woocommerce_store_api_checkout_order_processed', $order);
$expect_course = true;
$initError = ['status' => false, 'type' => 'validation_error', 'code' => 'invalid_email'];
check($gateway->process_payment(123)['result'] === 'failure', 'Blocks rejection');
unset($initError);
Voelgoed\PlatformCore\Commerce\CourseCheckout::restComplete(null, null, $request);
if (isset($argv[1])) {
    // The real vendor uses second-resolution references; model a later retry without waiting.
    $attempts = &$order->meta['_vgpc_paystack_v1']['attempts'];
    $oldRef = array_key_last($attempts);
    $attempts['123_1'] = $attempts[$oldRef];
    unset($attempts[$oldRef]);
    $order->meta['_paystack_txn_ref'] = '123_1';
}
$_POST['payment_method'] = 'paystack';
$actions = ['pay' => ['url' => '/native-pay']];
check(Voelgoed\PlatformCore\Commerce\CourseCheckout::orderActions($actions, $order) === $actions, 'Owner retains native Pay action');
$fixture_user = 79;
check(Voelgoed\PlatformCore\Commerce\CourseCheckout::orderActions($actions, $order) === [], 'Other user cannot see Pay action');
try { do_action('woocommerce_before_pay_action', $order); throw new RuntimeException('Wrong owner allowed'); } catch (EndOfRequest) {}
$fixture_user = 78;
$_POST['payment_method'] = 'other';
try { do_action('woocommerce_before_pay_action', $order); throw new RuntimeException('Wrong gateway allowed'); } catch (EndOfRequest) {}
$_POST['payment_method'] = 'paystack';
$fixture_revision = 'rev-2';
check(Voelgoed\PlatformCore\Commerce\CourseCheckout::orderActions($actions, $order) === [], 'Changed terms hide Pay');
try { do_action('woocommerce_before_pay_action', $order); throw new RuntimeException('Changed terms allowed'); } catch (EndOfRequest) {}
unset($fixture_revision);
do_action('woocommerce_before_pay_action', $order);
$originalItem = $order->line->id;
$order->method = 'paystack'; // Woo's order-pay form assigns the selected method before invoking the gateway.
check($order->line->id === $originalItem, 'Order-pay assignment preserves the persisted item ID');
$fixture_reference = '101';
check($gateway->process_payment(123)['result'] === 'success', 'Native order-pay retry');
check(count($order->meta['_vgpc_paystack_v1']['attempts']) === 2, 'Retry appends reference');
$existing = new FixtureRequest('POST', '/wc/store/v1/checkout/123');
$handler = ['callback' => [new FixtureCheckoutOrder(), 'get_response']];
$refusal = apply_filters('rest_dispatch_request', null, $existing, '/wc/store/v1/checkout/(?P<id>[\\d]+)', $handler);
check($refusal instanceof WP_Error && $refusal->code === 'vgpc_course_checkout' && $refusal->data['status'] === 409, 'Existing-order Blocks POST is refused');
check(apply_filters('rest_dispatch_request', null, new FixtureRequest('PATCH', '/wc/store/v1/checkout/123'), '', $handler) === null, 'Existing-order PATCH is not intercepted');
WC()->session->set('order_awaiting_payment', 123);
try {
    do_action('woocommerce_store_api_checkout_update_customer_from_request', null, $request);
    throw new RuntimeException('Frozen Blocks checkout allowed');
} catch (FixtureRouteException $e) {
    check($e->errorCode === 'vgpc_course_checkout' && $e->getCode() === 409, 'Blocks session refusal shape');
}
WC()->session->set('order_awaiting_payment', null);
check(Voelgoed\PlatformCore\Commerce\CourseCheckout::orderActions($actions, $order) === [], 'Unresolved retry hides Pay');
try { do_action('woocommerce_before_pay_action', $order); throw new RuntimeException('Unresolved retry allowed'); } catch (EndOfRequest) {}
unset($_POST['payment_method'], $fixture_reference, $fixture_course, $expect_course);
Voelgoed\PlatformCore\Commerce\CourseCheckout::restComplete(null, null, null);
$order = new WC_Order();
$order->customer = 78;
$fixture_course = true;
do_action('woocommerce_after_checkout_validation', [], $errors);
do_action('woocommerce_checkout_order_processed', 123, [], $order);
$pre = ['code' => 200];
check($gateway->process_payment(123)['result'] === 'failure', 'Interrupted initialization fails');
check(isset($order->meta['_paystack_txn_ref']) && !isset($order->meta['_vgpc_paystack_v1']), 'Interrupted native reference is retained without invented evidence');
check(Voelgoed\PlatformCore\Commerce\CourseCheckout::orderActions(['pay' => ['url' => '/native-pay']], $order) === [], 'Interrupted native reference hides Pay');
WC()->session->set('store_api_draft_order', 123);
class FixtureCartCheckout { public function get_response() {} }
class_alias(FixtureCartCheckout::class, 'Automattic\\WooCommerce\\StoreApi\\Routes\\V1\\Checkout');
$cartHandler = ['callback'=>[new FixtureCartCheckout(), 'get_response']];
$fixture_course = false;
$variant = new FixtureRequest('POST', '/wc/store/v1/CheckOut/123');
check(apply_filters('rest_dispatch_request', null, $variant, '', $handler) instanceof WP_Error, 'native reference remains protected without an opt-in');
foreach (['GET','PUT','PATCH'] as $method) {
    $draft = new FixtureRequest($method, '/wc/store/v1/CHECKOUT');
    apply_filters('rest_dispatch_request', null, $draft, '', $cartHandler);
    try {
        apply_filters('woocommerce_order_needs_payment', true, $order);
        throw new RuntimeException('Interrupted order allowed to resync');
    } catch (FixtureRouteException $e) {
        check($e->getCode() === 409, 'Interrupted draft rejected before resync');
    }
    apply_filters('rest_request_after_callbacks', null, $cartHandler, $draft);
    check(apply_filters('woocommerce_order_needs_payment', true, $order), 'unrelated pay decision unchanged');
}
$fixture_course = true;
$blocked = new class { public bool $blocked = false; public function has_errors() { return false; } public function add(...$args) { $this->blocked = true; } };
do_action('woocommerce_after_checkout_validation', [], $blocked);
check($blocked->blocked, 'Interrupted native reference blocks replacement');
WC()->session->set('store_api_draft_order', null);
$pre = false;
Voelgoed\PlatformCore\Commerce\CourseCheckout::restComplete(null, null, null);
check($gateway->process_payment(123)['result'] === 'failure', 'Interrupted issuance cannot be restarted');
unset($fixture_course);
function callback($expected, $method = 'verify_paystack_transaction') {
    try {
        $GLOBALS['gateway']->$method();
        throw new RuntimeException('Handler did not finish');
    } catch (EndOfRequest $end) {
        check($end->getMessage() === $expected, $expected);
    }
    check(array_filter($GLOBALS['filters']) === $GLOBALS['registered'], 'Leaked filter');
}
foreach (['invalid_email', 'duplicate_reference', 'unknown'] as $reason) {
    $order = new WC_Order();
    $initError = ['status' => false, 'type' => 'validation_error', 'code' => $reason];
    check($gateway->process_payment(123)['result'] === 'failure', 'Initialization must stop');
    $history = $order->get_meta('_vgpc_paystack_v1')['attempts'];
    $entry = reset($history);
    check(count($history) === 1 && $entry['state'] === ($reason === 'invalid_email' ? 'rejected' : 'issued')
        && !$order->paid && $order->stock === 10, 'Rejection classification');
    unset($initError);
}
foreach (['under','over','currency','domain','unissued','unpaid','missing','transport','preempt','merchant','valid'] as $case) {
    $order = new WC_Order();
    $code = 200;
    $pre = false;
    $gateway->secret_key = 'sk_test_' . 'fixture';
    $result = $gateway->process_payment(123);
    check(($result['result'] ?? '') === 'success', 'Redirect initialization');
    $ref = $order->get_meta('_paystack_txn_ref');
    $_REQUEST = ['reference' => $ref];
    $evidence = ['id' => 77, 'reference' => $ref, 'amount' => 5000, 'currency' => 'ZAR', 'callback_url' => WC()->api_request_url('WC_Gateway_Paystack'), 'domain' => 'test', 'status' => 'success'];
    switch ($case) {
        case 'under': $evidence['amount']--; break;
        case 'over': $evidence['amount']++; break;
        case 'currency': $evidence['currency'] = 'USD'; break;
        case 'domain': $evidence['domain'] = 'live'; break;
        case 'unissued': $_REQUEST['reference'] = $evidence['reference'] = '123_1'; break;
        case 'unpaid': $evidence['status'] = 'failed'; break;
        case 'missing': unset($evidence['id']); break;
        case 'transport': $code = 503; break;
        case 'preempt': $pre = ['code' => 200]; break;
        case 'merchant': $gateway->secret_key .= 'changed'; break;
        case 'valid':
            callback('redirect');
            callback('redirect');
            WC()->session->set('vgpc_paystack_return', null);
            callback('blocked');
            if (!isset($argv[1])) {
                callback('duplicate', 'process_webhooks');
            }
            check($order->paid === 1 && $order->stock === 8 && $order->transaction === $ref, 'Native effects');
            continue 2;
    }
    callback('blocked');
    check($order->paid === 0 && $order->status === 'pending' && $order->stock === 10, 'Unexpected native effect');
}
echo isset($argv[1]) ? "Installed Paystack 5.9.0 offline checks passed.\n" : "Offline gateway seam checks passed.\n";
