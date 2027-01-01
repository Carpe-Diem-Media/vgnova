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
    public function get_id() { return 501; }
    public function get_customer_id() { return $this->customer; }
    public function get_payment_method() { return 'paystack'; }
    public function get_billing_period() { return 'month'; }
    public function get_billing_interval() { return 1; }
    public function get_currency() { return 'ZAR'; }
    public function payment_method_supports($feature) { return in_array($feature, $GLOBALS['gateway']->supports, true); }
    public function is_manual() { return false; }
    public function get_items() { return [$GLOBALS['order']->line]; }
    public function get_parent_id() { return 123; }
    public function get_related_orders($fields, $type) { return [125]; }
    public function get_last_order($fields, $type) { return 125; }
    public function has_status($status) { return $this->status === $status; }
}
function wcs_order_contains_subscription($o, $type = 'parent') { return $type === 'parent' && (is_object($o) ? $o->get_id() : $o) === 123; }
function wcs_order_contains_renewal($o) { return (is_object($o) ? $o->get_id() : $o) === 125; }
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

function membershipTransport($url, $args, $data) {
    global $charges, $renewal, $outcome, $evidence, $order;
    if (str_ends_with($url, '/initialize/')) {
        check(json_decode($args['body'], true)['channels'] === ['card'], 'Only card signup');
        return $data;
    }
    if (str_ends_with($url, '/charge_authorization')) {
        $body = json_decode($args['body'], true);
        $ref = $body['reference'];
        check(str_starts_with($ref, '125_') && $body['amount'] === 6200 && $body['currency'] === 'ZAR'
            && $body['email'] === 'fixture@example.invalid' && $body['authorization_code'] === 'fictional'
            && Attempt::read($renewal)['attempts'][$ref]['state'] === 'issued', 'Bound renewal before transport');
        $charges[] = $ref;
        return ['status' => 'success'];
    }
    if (basename($url) === $order->get_meta('_paystack_txn_ref')) return $evidence;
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
