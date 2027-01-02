<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Commerce\PaystackAttempt as Attempt;
use Voelgoed\PlatformCore\Commerce\PaystackGateway;

class WC_Subscriptions_Product {
    public static function is_subscription($id) { return $id === 43; }
}
class WC_Subscription {
    public string $status = 'pending';
    public int $customer = 78;
    public int $id = 501;
    public array $renewals = [125];
    public function get_id() { return $this->id; }
    public function get_status() { return $this->status; }
    public function can_be_updated_to($status) { return $status === 'cancelled'; }
    public function cancel_order() { $this->status = 'cancelled'; }
    public function add_order_note($note) {}
    public function get_customer_id() { return $this->customer; }
    public function get_payment_method() { return 'paystack'; }
    public function get_billing_period() { return 'month'; }
    public function get_billing_interval() { return 1; }
    public function get_currency() { return 'ZAR'; }
    public function payment_method_supports($feature) { return in_array($feature, $GLOBALS['gateway']->supports, true); }
    public function is_manual() { return false; }
    public function get_items() { return [$GLOBALS['order']->line]; }
    public function get_parent_id() { return 123; }
    public function get_related_orders($fields, $type) { return $this->renewals; }
    public function get_last_order($fields, $type) { return max($this->renewals); }
    public function has_status($status) { return $this->status === $status; }
}
function wcs_order_contains_subscription($o, $type = 'parent') { return $type === 'parent' && (is_object($o) ? $o->get_id() : $o) === 123; }
function wcs_order_contains_renewal($o) { return in_array(is_object($o) ? $o->get_id() : $o, [125, 126], true); }
function wcs_order_contains_resubscribe($o) { return false; }
function wcs_order_contains_switch($o) { return false; }
function doing_action($hook) { return ($GLOBALS['adminAction'] ?? null) === $hook; }
function has_action($hook) { return !empty($GLOBALS['filters'][$hook]); }
function wc_get_payment_gateway_by_order($order) { return $GLOBALS['gateway']; }
function wcs_get_objects_property($order, $key) { return $key === 'order_key' ? 'fixture-key' : $order->get_payment_method(); }
function is_email($email) { return filter_var($email, FILTER_VALIDATE_EMAIL); }
function wcs_get_subscription($id) { return $GLOBALS['agreement']; }
function wcs_get_subscriptions_for_order($o, $args) { return [$GLOBALS['agreement']]; }
function wcs_get_subscriptions_for_renewal_order($o) { return [$GLOBALS['agreement']]; }

function is_wc_endpoint_url($key) { return isset($GLOBALS['wp']->query_vars[$key]); }
function get_query_var($key) { return $GLOBALS['wp']->query_vars[$key]; }
function wc_print_notice($message, $type) { echo $message; }
function wc_nocache_headers() {}
function wc_get_var(&$value, $default) { return $value ?? $default; }
function wc_clean($value) { return $value; }
function wc_notice_count($type) { return 0; }
class OrderPayRedirect extends Error {}
function wp_redirect($url) {
    check(str_starts_with($url, 'https://checkout.paystack.com/'), 'Native recovery URL');
    throw new OrderPayRedirect('redirect');
}
function wp_nonce_field($action, $name, $referer) { $GLOBALS['nonce'] = $action; }
function wp_verify_nonce($nonce, $action) { return $nonce === $action ? 1 : false; }
function esc_html($value) { return htmlspecialchars($value); }
function _x($value, ...$args) { return $value; }
function wcs_is_subscription($sub) { return $sub instanceof WC_Subscription; }
function user_can($id, $capability, $sub) { return $id === 78 && $sub === 501; }
class WC_Subscriptions_Core_Plugin {
    public static function instance() { return new self(); }
    public function get_cart_handler($class) { return $GLOBALS['cartHandler']; }
}

function membershipTransport($url, $args, $data) {
    global $charges, $renewal, $outcome, $evidence, $order;
    if (str_ends_with($url, '/initialize/')) {
        check(json_decode($args['body'], true)['channels'] === ['card'], 'Only card signup');
        return $data;
    }
    if (str_ends_with($url, '/charge_authorization')) {
        $body = json_decode($args['body'], true);
        $ref = $body['reference'];
        check(str_starts_with($ref, $renewal->id . '_') && $body['amount'] === 6200 && $body['currency'] === 'ZAR'
            && $body['email'] === ($renewal->id === 125 ? 'fixture@example.invalid' : 'changed@example.invalid')
            && $body['authorization_code'] === ($renewal->id === 125 ? 'fictional' : 'replacement-card')
            && Attempt::read($renewal)['attempts'][$ref]['state'] === 'issued', 'Bound renewal before transport');
        $charges[] = $ref;
        return ['status' => 'success'];
    }
    if (basename($url) === $order->get_meta('_paystack_txn_ref')) return $evidence;
    if (basename($url) === ($GLOBALS['recovery']['reference'] ?? null)) return $GLOBALS['recovery'];
    check(basename($url) === $renewal->get_meta('_paystack_txn_ref'), 'Verify current renewal');
    return ['reference' => basename($url), 'amount' => 6200, 'currency' => 'ZAR', 'domain' => 'test',
        'id' => 800 + count($charges), 'status' => $outcome];
}

$membershipFixture = true;
$fixture_user = 78;
$pmprowoo_product_levels = [42 => 9];
$agreement = new WC_Subscription();
$order = new WC_Order();
$order->customer = 78;
$order->line->quantity = 1;
$order->line->variation = 43;
$pre = false;
$code = 200;
unset($fixture_course, $expect_course, $initError);
$_POST = [];
check($gateway->process_payment(123)['result'] === 'failure' && !$order->meta, 'Default-off signup');
define('VGPC_PAYSTACK_MEMBERSHIPS', true);
$gateway = new PaystackGateway();
$gateway->testmode = true;
$gateway->payment_page = 'redirect';
$gateway->split_payment = false;
$gateway->public_key = 'pk_test_' . 'fixture';
$gateway->secret_key = 'sk_test_' . 'fixture';
$registered = array_filter($filters);
check(in_array('subscriptions', $gateway->supports, true) && !$gateway->saved_cards, 'Explicit subscription capability');
$fixture_user = 79;
check($gateway->process_payment(123)['result'] === 'failure' && !$order->meta, 'Wrong purchaser');
$fixture_user = 78;
foreach ([false, true] as $reusable) {
    $order->meta = [];
    check($gateway->process_payment(123)['result'] === 'success', 'Membership signup');
    $ref = $order->get_meta('_paystack_txn_ref');
    $_REQUEST = ['reference' => $ref];
    $evidence = ['id' => 501, 'domain' => 'test', 'amount' => 5000, 'currency' => 'ZAR',
        'reference' => $ref, 'status' => 'success', 'customer' => ['email' => 'fixture@example.invalid'],
        'authorization' => ['reusable' => $reusable, 'channel' => 'card', 'authorization_code' => 'fictional']];
    if ($reusable) {
        $evidence['status'] = 'failed';
        callback('blocked');
        check(!$order->paid && !apply_filters('wcs_setup_cart_for_subscription_initial_payment', true, $order),
            'Declined signup preserves the original order-pay path');
        if (isset($argv[2])) {
            require $argv[2] . '/includes/class-wcs-cart-renewal.php';
            require $argv[2] . '/includes/class-wcs-cart-initial-payment.php';
            $wp = (object) ['query_vars' => ['order-pay' => 123]];
            $_GET = ['pay_for_order' => 'true', 'key' => 'fixture-key'];
            (new ReflectionClass(WCS_Cart_Initial_Payment::class))->newInstanceWithoutConstructor()->maybe_setup_cart();
            $_GET = [];
        }
        do_action('woocommerce_before_pay_action', $order);
        // The vendor uses whole-second references, so simulate the next customer submission.
        if (isset($argv[1])) sleep(1);
        $fixture_reference = '901';
        check($gateway->process_payment(123)['result'] === 'success', 'Signup retry on same order');
        $ref = $order->get_meta('_paystack_txn_ref');
        $_REQUEST = ['reference' => $ref];
        $evidence['reference'] = $ref;
        $evidence['id']++;
        $evidence['status'] = 'success';
    }
    callback($reusable ? 'redirect' : 'blocked');
    check($order->paid === (int) $reusable && !str_contains(serialize($order->meta), 'fictional'), 'Reusable signup only');
}
check(apply_filters('wc_subscriptions_object_data', $order->meta + ['keep' => 1]) === ['keep' => 1], 'No copied payment authority');
$agreement->status = 'on-hold';
$renewal = new WC_Order();
$renewal->id = 125;
$renewal->email = $order->email = 'changed@example.invalid';
$renewal->total = '62';
$renewal->customer = 78;
$renewal->line = clone $order->line;
$charges = [];
$outcome = 'failed';
$dispatch = static fn() => do_action('woocommerce_scheduled_subscription_payment_paystack', 62.0, $GLOBALS['renewal']);
$agreement->status = 'pending-cancel';
$dispatch();
$agreement->status = 'on-hold';
$agreement->customer++;
$dispatch();
$agreement->customer--;
$gateway->renew(63, $renewal);
$evidence['customer']['email'] = 'changed@example.invalid';
$dispatch();
$evidence['customer']['email'] = 'fixture@example.invalid';
check(!$charges && !$renewal->meta, 'Cancelled, unrelated, wrong amount and changed mandate isolated');
$dispatch();
check(count($charges) === 1 && $renewal->status === 'failed' && !$renewal->paid, 'Verified decline');
$dispatch();
check(count($charges) === 1, 'Failed order requires WCS retry transition');
$declined = clone $renewal;
$outcome = 'pending';
$adminAction = 'woocommerce_order_action_wcs_retry_renewal_payment';
check($agreement->payment_method_supports('subscription_date_changes'), 'WCS retry eligibility');
if (isset($argv[2])) {
    require $argv[2] . '/includes/admin/class-wcs-admin-meta-boxes.php';
    WCS_Admin_Meta_Boxes::process_retry_renewal_payment_action_request($renewal);
} else {
    $dispatch();
}
unset($adminAction);
$dispatch();
check(count(array_unique($charges)) === 2 && count($charges) === 2 && !$renewal->paid, 'Uncertain charge never reissued');
$outcome = 'success';
$paidActions = [];
$pendingRenewal = clone $renewal;
$agreement->status = 'cancelled';
$_REQUEST = ['reference' => $charges[1]];
callback('blocked');
$conflict = Attempt::read($renewal)['attempts'][$charges[1]];
check(!$renewal->paid && $conflict === ['state' => 'conflict', 'transaction' => 802], 'Late capture after cancellation');
$agreement->status = 'on-hold';
$renewal = clone $pendingRenewal;
if (isset($argv[1])) {
    installedWebhook($charges[1]);
} else {
    signedWebhook($charges[1]);
    callback('redirect', 'process_webhooks');
    callback('duplicate', 'process_webhooks');
    check($paidActions === [[125, $charges[1]]], 'One asynchronous renewal dispatch');
}
$renewal = $pendingRenewal;
$dispatch();
$dispatch();
check(count($charges) === 2 && $renewal->paid === 1 && $renewal->transaction === $charges[1]
    && $order->paid === 1 && $order->transaction === $ref, 'Recovered once on renewal only');
echo "Guarded membership signup, renewal, decline, retry, uncertainty and isolation passed.\n";

// Replay the verified decline as a customer recovery through the native order-pay form.
$renewal = clone $declined;
$charges = [$charges[0]];
$wp = (object) ['query_vars' => ['order-pay' => 125]];
$_GET = ['pay_for_order' => 'true', 'key' => 'fixture-key'];
$cartHandler = isset($argv[2]) ? (new ReflectionClass(WCS_Cart_Renewal::class))->newInstanceWithoutConstructor()
    : new class { public function maybe_setup_cart() { throw new RuntimeException('Cart rebuilt'); } };
if (isset($argv[2])) {
    require $argv[2] . '/includes/class-wc-subscriptions-change-payment-gateway.php';
    require $argv[2] . '/includes/gateways/class-wc-subscriptions-core-payment-gateways.php';
    foreach ([WC_Subscriptions_Core_Payment_Gateways::class, WC_Subscriptions_Change_Payment_Gateway::class] as $handler) {
        add_filter('woocommerce_available_payment_gateways', [$handler, 'get_available_payment_gateways']);
    }
}
WC()->session->set('order_awaiting_payment', 125);
WC()->session->set('store_api_draft_order', 125);
add_action('template_redirect', [$cartHandler, 'maybe_setup_cart'], 100);
do_action('wp');
check(!has_action('template_redirect'), 'Guarded order-pay keeps the renewal out of cart');
check(WC()->get_available_payment_gateways() === ['paystack' => $gateway], 'Paystack available on failed order-pay GET');
$fixture_user = 79;
ob_start();
do_action('woocommerce_pay_order_before_submit');
check(!str_contains(ob_get_clean(), 'checkbox'), 'No consent field for nonowner');
$fixture_user = 78;
ob_start();
do_action('woocommerce_pay_order_before_submit');
$form = ob_get_clean();
check(str_contains($form, '#501') && str_contains($form, 'checkbox') && !str_contains($form, 'checked'), 'Explicit subscription consent');
$registered = array_filter($filters);
$consent = ['vgpc_renewal_nonce' => $nonce, 'vgpc_renewal_consent' => 'yes'];
$calls = $fixture_transport_calls;
foreach ([[], ['vgpc_renewal_nonce' => $nonce], ['vgpc_renewal_nonce' => 'stale'] + $consent] as $_POST) {
    check($gateway->process_payment(125)['result'] === 'failure', 'Consent required');
}
$_POST = $consent;
$fixture_user = 79;
check($gateway->process_payment(125)['result'] === 'failure', 'Only owner');
$fixture_user = 78;
$agreement->id = 502;
check($gateway->process_payment(125)['result'] === 'failure', 'Wrong subscription');
$agreement->id = 501;
$agreement->status = 'pending-cancel';
check($gateway->process_payment(125)['result'] === 'failure', 'No recovery after cancellation');
$agreement->status = 'on-hold';
check($calls === $fixture_transport_calls, 'Refusals before transport');
$renewal->status = 'pending';
$outcome = 'pending';
$dispatch();
check(count($charges) === 2 && $gateway->process_payment(125)['result'] === 'failure', 'Scheduled retry won');
$outcome = 'failed';
$dispatch();
check($gateway->process_payment(125)['result'] === 'failure', 'Prior consent expired with retry');
ob_start();
do_action('woocommerce_pay_order_before_submit');
ob_end_clean();
$_POST['vgpc_renewal_nonce'] = $nonce;
$fixture_reference = '902';
if (isset($argv[3])) {
    check(hash_file('sha256', $argv[3]) === 'c915bb59f3196647ec31a9555b5c79093cce8ad395c863342d0f1c4f545dc393', 'Woo 11.4.2 form handler');
    class FixtureOrderStatus { public const CHECKOUT_DRAFT = 'checkout-draft'; }
    class FixtureUsers { public static function should_user_verify_order_email(...$args) { return false; } }
    class_alias(FixtureOrderStatus::class, 'Automattic\WooCommerce\Enums\OrderStatus');
    class_alias(FixtureUsers::class, 'Automattic\WooCommerce\Internal\Utilities\Users');
    require $argv[3];
    $registered = array_filter($filters);
    $_POST += ['woocommerce_pay' => '1', 'payment_method' => 'paystack'];
    $_REQUEST = ['woocommerce-pay-nonce' => 'woocommerce-pay', '_wpnonce' => ''];
    try {
        WC_Form_Handler::pay_action();
        throw new RuntimeException('No Woo order-pay redirect');
    } catch (OrderPayRedirect $end) {
        ob_end_clean();
        check($end->getMessage() === 'redirect', 'Woo POST with matching session');
    }
} else {
    check($gateway->process_payment(125)['result'] === 'success', 'Recovery redirect');
}
$replacement = $renewal->get_meta('_paystack_txn_ref');
$recovery = ['reference' => $replacement, 'amount' => 6200, 'currency' => 'ZAR', 'domain' => 'test',
    'id' => 907, 'status' => 'pending', 'customer' => ['email' => 'changed@example.invalid'],
    'authorization' => ['reusable' => true, 'channel' => 'card', 'authorization_code' => 'replacement-card']];
$_REQUEST = ['reference' => $replacement];
$dispatch();
check(count($charges) === 2 && !$renewal->paid && $gateway->process_payment(125)['result'] === 'failure',
    'Uncertain recovery blocks repeat and scheduled charge');
$issued = clone $renewal;
$recovery['status'] = 'failed';
callback('blocked');
check(Attempt::read($renewal)['attempts'][$replacement]['state'] === 'declined', 'Recovery decline');
$recovery['status'] = 'success';
$renewal = clone $issued;
$recovery['authorization']['reusable'] = false;
callback('blocked');
$dispatch();
check(Attempt::read($renewal)['attempts'][$replacement]['state'] === 'conflict' && !$renewal->paid
    && count($charges) === 2, 'Non-reusable capture requires review');
$recovery['authorization']['reusable'] = true;
$renewal = clone $issued;
if (isset($argv[2])) {
    require $argv[2] . '/includes/class-wcs-user-change-status-handler.php';
    check(!WCS_User_Change_Status_Handler::validate_request(79, $agreement, 'cancelled', '501on-hold')
        && WCS_User_Change_Status_Handler::validate_request(78, $agreement, 'cancelled', '501on-hold'), 'Native cancellation ownership');
    WCS_User_Change_Status_Handler::change_users_subscription($agreement, 'cancelled');
} else {
    $agreement->cancel_order();
}
callback('blocked');
check(!$renewal->paid && $agreement->status === 'cancelled', 'Cancellation before return');
$agreement->status = 'on-hold';
$renewal = clone $issued;
$paidActions = [];
if (isset($argv[1])) {
    installedWebhook($replacement);
    callback('redirect');
} else {
    signedWebhook($replacement);
    callback('redirect', 'process_webhooks');
    callback('duplicate', 'process_webhooks');
}
callback('redirect');
check($renewal->paid === 1 && $paidActions === [[125, $replacement]] && !str_contains(serialize($renewal->meta), 'replacement-card'),
    'One completion without stored card code');
$prior = $renewal;
$agreement->renewals = [126, 125];
$renewal = clone $declined;
$renewal->id = 126;
$renewal->meta = [];
$renewal->status = 'pending';
$renewal->email = 'later@example.invalid';
$prior->refunds = [1];
$calls = $fixture_transport_calls;
$dispatch();
$prior->refunds = [];
$agreement->id = 502;
$dispatch();
$agreement->id = 501;
check($fixture_transport_calls === $calls && !$renewal->meta, 'Refunded and unrelated sources stop before Verify');
$recovery['authorization']['authorization_code'] = 'changed';
$dispatch();
check(count($charges) === 2 && !$renewal->meta, 'Changed replacement never falls back to signup');
$recovery['authorization']['authorization_code'] = 'replacement-card';
$outcome = 'success';
$dispatch();
check(count($charges) === 3 && $renewal->paid === 1 && $prior->transaction === $replacement && $order->transaction === $ref,
    'Next renewal uses replacement only, preserving earlier billing');
echo "Member consent, order-pay, retry competition, cancellation and replacement billing passed.\n";
