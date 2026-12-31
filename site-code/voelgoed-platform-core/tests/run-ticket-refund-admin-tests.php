<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Commerce\TicketRefundAdmin;

function check($ok, $message) { if (!$ok) throw new LogicException($message); }
function add_action($hook, $fn, $priority = 10, $args = 1) { $GLOBALS['hooks'][$hook][$priority][] = $fn; }
function do_action($hook, ...$args) {
    $list = $GLOBALS['hooks'][$hook] ?? [];
    ksort($list);
    foreach ($list as $callbacks) foreach ($callbacks as $fn) $fn(...$args);
}
function doing_action($hook) { return $hook === 'wp_ajax_woocommerce_refund_line_items'; }
function current_user_can($cap, ...$args) { return $GLOBALS['authorized']; }
function wp_create_nonce($action) { return substr(hash('sha256', $action), 0, 10); }
function wp_verify_nonce($nonce, $action) { return $nonce === wp_create_nonce($action); }
function esc_attr($value) { return htmlspecialchars((string) $value); }
function esc_html($value) { return esc_attr($value); }
function wc_get_order($id) { return $GLOBALS['orders'][$id] ?? false; }
function wc_get_orders($args) { return array_values(array_filter($GLOBALS['orders'], fn($o) => $o instanceof WC_Order_Refund)); }
function get_posts($args) { return array_keys($GLOBALS['tickets']); }
function get_post_meta($id, $key, $single = false) {
    $data = $GLOBALS['postCache'][$id] ??= $GLOBALS['tickets'][$id] ?? ['_tc_is_ticket' => 'yes'];
    return $single ? ($data[$key] ?? '') : (isset($data[$key]) ? [$data[$key]] : []);
}
function clean_post_cache($id) { unset($GLOBALS['postCache'][$id]); }
function get_post_status($id) { return $GLOBALS['tickets'][$id]['status']; }
function wp_get_post_parent_id($id) { return $GLOBALS['tickets'][$id]['parent']; }
function get_post_type($id) { return 'tc_tickets_instances'; }
function update_post_meta($id, $key, $value) { $GLOBALS['tickets'][$id][$key] = $value; clean_post_cache($id); return true; }
function wp_trash_post($id) {
    check($GLOBALS['accepted'], 'No pre-trash');
    if ($GLOBALS['trashFails']) return false;
    $GLOBALS['tickets'][$id]['status'] = 'trash';
    return true;
}
function wp_die($message) { throw new RuntimeException($message); }
class Lock {
    public static function lock_order($id, $timeout) { return $GLOBALS['lock']; }
}
class_alias(Lock::class, 'Automattic\WooCommerce\StoreApi\Utilities\OrderController');
class Data {
    public array $meta = [];
    function get_meta($key, ...$args) { return $this->meta[$key] ?? ''; }
    function update_meta_data($key, $value) { $this->meta[$key] = $value; }
    function delete_meta_data($key) { unset($this->meta[$key]); }
    function save_meta_data() { $GLOBALS['orders'][$this->id] = clone $this; }
    function get_id() { return $this->id; }
    function read_meta_data($force) { check($force, 'Force metadata readback'); $this->meta = $GLOBALS['orders'][$this->id]->meta; }
    function get_currency() { return 'ZAR'; }
}
class Line extends Data {
    function __construct(public int $id, public string $total, public int $quantity) {}
    function get_quantity() { return $this->quantity; }
    function get_total() { return $this->total; }
    function get_total_tax() { return '0'; }
    function get_subtotal() { return '2000.00'; }
    function get_product_id() { return 31; }
    function get_variation_id() { return 0; }
    function get_order_id() { return 10; }
    function get_order() { return wc_get_order(10); }
    function get_type() { return 'line_item'; }
}
class WC_Order extends Data {
    public int $id = 10;
    public array $items;
    public string $total = '1800';
    function get_total() { return $this->total; }
    function get_items() { return $this->items; }
    function is_paid() { return true; }
    function get_date_paid() { return 123; }
    function add_order_note($text) { $GLOBALS['notes'][] = $text; }
}
class WC_Order_Refund extends Data {
    public int $id = 0;
    public bool $paid = false;
    public array $lines;
    function __construct(public string $amount, int $qty = 0) {
        $line = new Line(0, '-'.$amount, $qty);
        $line->meta['_refunded_item_id'] = 11;
        $this->lines = ['new:line_items0' => $line];
    }
    function get_parent_id() { return 10; }
    function get_items() { return $this->lines; }
    function get_amount() { return $this->amount; }
    function get_refunded_payment() { return $this->paid; }
    function save() {
        try { do_action('woocommerce_before_order_refund_object_save', $this); }
        catch (RuntimeException) { return; }
        if (!$this->id) $this->id = 90 + count($GLOBALS['orders']);
        $this->save_meta_data();
    }
}
function fixture() {
    global $orders, $tickets, $lock, $authorized, $accepted, $trashFails, $notes, $tc_woocommerce_bridge;
    $GLOBALS['postCache'] = [];
    $authorized = $lock = true;
    $accepted = $trashFails = false;
    $notes = [];
    $tc_woocommerce_bridge = new class { function invalidate_event_sold_count_cache() {} };
    $order = new WC_Order();
    $order->items = [11 => new Line(11, '1800', 4)];
    $order->meta['_vgmp_attendee_holds'] = [11 => [
        ['id'=>5, 'price'=>400.0, 'instance'=>101], ['id'=>6, 'price'=>'400', 'instance'=>102],
    ]];
    $orders = [10 => $order];
    $tickets = array_fill_keys([101,102,103,104], ['status'=>'publish','parent'=>10,'item_id'=>11,'ticket_type_id'=>31]);
    $tickets[102] += ['first_name'=>'Mia <A>', 'last_name'=>'Test', 'owner_email'=>'private@example.invalid', 'ticket_code'=>'private-code'];
    $_POST = ['order_id'=>'10','api_refund'=>'true','security'=>wp_create_nonce('order-item')];
}
function menu() {
    ob_start();
    do_action('woocommerce_after_order_itemmeta', 11, wc_get_order(10)->items[11], null);
    return ob_get_clean();
}
function choose($ticket, $mode = 'cancel') {
    check(preg_match('/value="('.$mode.':'.$ticket.':[a-z0-9]+)"/', menu(), $m), "Missing $mode $ticket");
    $_POST['vgpc_ticket'] = $m[1];
}
function process(WC_Order_Refund $r, bool $success = true, ?Closure $during = null) {
    global $orders, $accepted;
    $accepted = false;
    $r->save(); // update_taxes
    $r->save(); // calculate_totals
    try {
        do_action('woocommerce_create_refund', $r, ['refund_id'=>0,'refund_payment'=>$_POST['api_refund']==='true']);
    } catch (RuntimeException) {
        unset($orders[$r->id]);
        return false;
    }
    $r->save();
    check($r->id && wc_get_order($r->id)->get_meta('_vgpc_ticket_refund'), 'Persist selection before gateway');
    if (!$success) { unset($orders[$r->id]); return false; }
    $accepted = $r->paid = true;
    $r->save();
    if ($during) $during();
    do_action('woocommerce_order_refunded', 10, $r->id);
    return true;
}
$file = dirname(__DIR__, 3).'/voelgoed-platform-core/includes/Commerce/TicketRefundAdmin.php';
require $file;
check(empty($hooks), 'Disabled on load');
TicketRefundAdmin::register();
fixture();
check(str_contains(menu(), '#102 — Mia &lt;A&gt; Test') && !str_contains(menu(), 'private'), 'Escaped name and ID only');
$authorized = false;
check(menu() === '', 'No attendee disclosure');
$authorized = true;
check(str_contains(menu(), '400.00') && str_contains(menu(), '500.00'), 'Saved member and base prices');
choose(102);
check(process(new WC_Order_Refund('400')), 'Exact member refund');
check($tickets[102]['_tc_refunded'] === 91 && $tickets[102]['status'] === 'trash', 'Exact cancellation');
foreach ($tickets as &$ticket) if (empty($ticket['_tc_refunded'])) $ticket['status'] = 'publish';
unset($ticket);
check(array_column($tickets, 'status') === ['publish','trash','publish','publish'], 'Bridge recovery preserves siblings');
check(!process(new WC_Order_Refund('400')), 'Replay');
choose(101, 'credit');
check(process(new WC_Order_Refund('20')) && $tickets[101]['status'] === 'publish' && !isset($tickets[101]['_tc_refunded']), 'Partial money only');
check(!process(new WC_Order_Refund('20')), 'Partial replay');
choose(104);
check(process(new WC_Order_Refund('500')) && $tickets[104]['status'] === 'trash', 'Full-price sibling');

function absint($value) { return abs((int) $value); }
function check_ajax_referer($action, $key) { check(wp_verify_nonce($_POST[$key], $action), 'Nonce'); }
$_POST['refund_id'] = [91];
try {
    do_action('wp_ajax_woocommerce_delete_refund');
    throw new LogicException('Protected refund deletion');
} catch (RuntimeException) {}
$ordinary = new WC_Order_Refund('10');
$ordinary->id = 200;
$orders[200] = $ordinary;
$_POST['refund_id'] = [200];
do_action('wp_ajax_woocommerce_delete_refund');

foreach ([
    'missing' => function () { unset($_POST['vgpc_ticket']); },
    'stale' => function () { $_POST['vgpc_ticket'] .= 'x'; },
    'authorization' => function () { $GLOBALS['authorized'] = false; },
    'nonce' => function () { $_POST['security'] = ''; },
    'order' => function () { $_POST['order_id'] = '12'; },
    'busy' => function () { $GLOBALS['lock'] = false; },
    'manual' => function () { $_POST['api_refund'] = 'false'; },
    'checked in' => function () { $GLOBALS['tickets'][102]['tc_checkins'] = [['direction'=>'in']]; },
    'changed owner' => function () { $GLOBALS['tickets'][102]['first_name'] = 'New'; },
    'wrong parent' => function () { $GLOBALS['tickets'][102]['parent'] = 12; },
    'wrong item' => function () { $GLOBALS['tickets'][102]['item_id'] = 13; },
    'wrong product' => function () { $GLOBALS['tickets'][102]['ticket_type_id'] = 32; },
    'duplicate hold' => function () { wc_get_order(10)->meta['_vgmp_attendee_holds'][11][0]['instance'] = 102; },
    'price changed' => function () { wc_get_order(10)->items[11]->total = '1799'; },
    'prior unallocated credit' => function () {
        $prior = new WC_Order_Refund('10');
        $prior->id = 71;
        $prior->paid = true;
        $prior->save_meta_data();
    },
    'legacy claim' => function () { wc_get_order(10)->items[11]->meta['_vgmp_claim_source'] = 'ticket_claim'; },
] as $case => $change) {
    fixture();
    choose(102);
    $change();
    $GLOBALS['postCache'] = []; // New staff AJAX request after the order screen.
    $child = new WC_Order_Refund('400');
    check(!process($child) && !$child->id && !$accepted, $case);
}
fixture();
choose(102);
check(!process(new WC_Order_Refund('450')), 'No average');
check(!process(new WC_Order_Refund('400', -1)), 'No quantity conversion');
$extra = new WC_Order_Refund('400');
$extra->lines[] = new Line(0, '-10', 0);
check(!process($extra), 'Mixed credit');
choose(102, 'credit');
check(!process(new WC_Order_Refund('400')), 'No whole-seat adjustment');
unset($_POST['vgpc_ticket']);
$blank = new WC_Order_Refund('1800');
$blank->lines = [];
check(!process($blank), 'No unallocated order credit');

fixture();
choose(101);
check(process(new WC_Order_Refund('400')), 'First refund');
choose(102);
check(process(new WC_Order_Refund('400')), 'Second refund');
choose(103);
check(process(new WC_Order_Refund('500')), 'Third refund');
choose(104);
check(!process(new WC_Order_Refund('500')), 'Order balance held');

fixture();
choose(102);
check(!process(new WC_Order_Refund('400'), false) && $tickets[102]['status'] === 'publish', 'Failed gateway');
check(!process(new WC_Order_Refund('400')), 'Uncertain gateway replay held');
fixture();
choose(102);
check(process(new WC_Order_Refund('400'), true, function () { $GLOBALS['tickets'][102]['tc_checkins'] = [1]; })
    && $notes && $tickets[102]['status'] === 'publish' && isset($orders[91]), 'Scan during payment held');
fixture();
choose(102);
$provisional = new WC_Order_Refund('400');
$provisional->save();
$tickets[102]['tc_checkins'] = [1];
check(!process($provisional), 'Scan after provisional save stops the gateway');
fixture();
choose(102);
$trashFails = true;
check(process(new WC_Order_Refund('400')) && $notes && isset($orders[91]) && !process(new WC_Order_Refund('400')), 'Failed cancellation holds retry');
echo "Ticket refund admin checks passed.\n";
