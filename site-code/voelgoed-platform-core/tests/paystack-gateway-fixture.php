<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Plugin;

// The optional plugin path exercises the installed vendor code with the same offline transport.
define('ABSPATH', __DIR__ . '/');
define('WC_PAYSTACK_VERSION', '5.9.0');
function get_woocommerce_currency() { return 'ZAR'; }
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
            $ref = $id . '_100';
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
function wp_salt($key) { return 'offline'; }
function wp_die(...$args) { throw new EndOfRequest('blocked'); }
function status_header($code) { throw new EndOfRequest('duplicate'); }
function wp_safe_redirect($url) { check($url === '/receipt', 'Receipt target'); throw new EndOfRequest('redirect'); }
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
    $args = apply_filters('http_request_args', $args + ['method' => $method, 'sslverify' => true], $url);
    $pre = apply_filters('pre_http_request', $GLOBALS['pre'] ?? false, $args, $url);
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
