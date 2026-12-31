<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Commerce\CourseFulfilment;
use Voelgoed\PlatformCore\Commerce\PaystackAttempt;

require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/CourseFulfilment.php';

final class NativeWriter {
    public static function instance(): self { static $vendor; return $vendor ??= new self(); }
    public function create_user_course(): void { ++$GLOBALS['nativeWrites']; }
    public function change_order_status(): void { ++$GLOBALS['nativeWrites']; }
}
class_alias(NativeWriter::class, 'Masteriyo\Addons\WcIntegration\WcIntegrationAddon');
function has_action($name, $callback) { return in_array($callback, $GLOBALS['filters'][$name] ?? [], true) ? 10 : false; }
function masteriyo_get_course_contents($id) {
    check($id === 56, 'trusted course');
    return $GLOBALS['hasCurriculum'] ? [$GLOBALS['section'], new Model(['post_type'=>'mto-lesson','id'=>30])] : [];
}
function wc_get_logger() { return new class {
    public function error($message, $args) { $GLOBALS['reviews'][] = $args['order_id']; }
}; }
function wp_next_scheduled($hook, $args) { return isset($GLOBALS['jobs'][$args[1]]); }
function wp_schedule_single_event($time, $hook, $args, $errors) {
    if (!$GLOBALS['schedule']) return false;
    $GLOBALS['jobs'][$args[1]] = [$hook, ...$args];
    return true;
}
class WC_Email {
    public string $enabled = 'yes';
    public function trigger($id, $order) {
        if (apply_filters('woocommerce_email_enabled_customer_processing_order', true, $order, $this)) {
            $send = apply_filters('woocommerce_mail_callback', 'wp_mail', $this);
            $send($order->get_billing_email(), 'Order', 'Body', '', []);
        }
    }
}
function is_email($email) { return $email === 'fixture@example.invalid'; }
function wp_mail(...$args) {
    $record = PaystackAttempt::read($GLOBALS['order']);
    check($record['course_activations'][51]['verified'] && $record['course_receipt']['state'] === 'claimed',
        'access and durable claim before mail');
    $GLOBALS['captures'][] = $args[0];
    return $GLOBALS['accepted'];
}
function runJob(int $retry = 0): void {
    $job = $GLOBALS['jobs'][$retry];
    unset($GLOBALS['jobs'][$retry]);
    do_action(...$job);
}

define('VGPC_PAID_COURSE_FULFILMENT', true);
$filters = $jobs = $reviews = $captures = [];
$accepted = $schedule = true;
$nativeWrites = 0;
CourseFulfilment::register();
do_action('wp_loaded');
rejected(fn() => CourseFulfilment::requireReady());
foreach (['woocommerce_new_order','woocommerce_update_order','woocommerce_order_status_changed'] as $name) {
    add_action($name, [NativeWriter::instance(), str_contains($name, 'status') ? 'change_order_status' : 'create_user_course']);
}
do_action('wp_loaded');
CourseFulfilment::requireReady();
firstPurchase();
do_action('woocommerce_update_order', 123, $order);
do_action('woocommerce_order_status_changed', 123, 'pending', 'processing', $order);
(new WC_Email())->trigger(123, $order);
check(!$nativeWrites && !$captures, 'no competing enrolment or early receipt');
$paidHook = 'vgpc_paystack_order_paid';
$schedule = false;
do_action($paidHook, 123);
check($reviews === [123] && !$jobs && !$wpdb->writes, 'failed enqueue requires review');
$schedule = true;
$reviews = [];
$hasCurriculum = false;
$before = PaystackAttempt::read($order);
do_action($paidHook, 123);
runJob();
check($reviews === [123] && !$jobs && !$wpdb->writes && !$captures && !$wpdb->refundHeld
    && PaystackAttempt::read($order) === $before, 'empty curriculum requires review without activation or receipt');

// Recheck the same paid order after the protected lesson becomes available.
$hasCurriculum = true;
do_action('woocommerce_order_action_vgpc_check_course', $order);
do_action($paidHook, 123);
check(count($jobs) === 1, 'coalesced reconciliation');
OrderLock::$available = false;
rejected(fn() => do_action('woocommerce_create_refund', new WC_Order_Refund()));
runJob();
check(!$wpdb->writes && isset($jobs[1]), 'busy order deferred');
OrderLock::$available = true;
runJob(1);
check($wpdb->writes === 1 && $wpdb->promotions === 1 && !$wpdb->refundHeld && $captures === ['fixture@example.invalid']
    && PaystackAttempt::read($order)['course_receipt']['state'] === 'accepted', 'one durable activation and receipt');
do_action($paidHook, 123);
runJob();
check($wpdb->writes === 1 && count($captures) === 1, 'replay refused');
firstPurchase();
$refund = new WC_Order_Refund();
do_action('woocommerce_create_refund', $refund);
do_action('woocommerce_before_order_refund_object_save', $refund);
do_action($paidHook, 123);
runJob();
check(!$wpdb->writes && isset($jobs[1]), 'refund writer excludes worker');
$wpdb->refund = 9;
do_action('woocommerce_after_order_refund_object_save', $refund);
runJob(1);
check(!$wpdb->writes && !$jobs && !$wpdb->refundHeld, 'stored child vetoes stale parent');
foreach ([
    'conflicting native expiry' => fn() => $GLOBALS['course']->v['enrollment_expiration_enabled'] = true,
    'preview' => fn() => $GLOBALS['lesson']->v['enable_preview'] = true,
    'unpaid' => fn() => $GLOBALS['order']->status = 'pending',
    'foreign' => fn() => $GLOBALS['wpdb']->rows = [(object)['status'=>'active']],
    'cookie' => fn() => $_COOKIE['auth'] = 'fixture',
    'unknown update listener' => fn() => $GLOBALS['wp_filter']['masteriyo_update_user_course'] = (object)['callbacks'=>[10=>[['function'=>fn()=>null]]]],
    'unknown listener' => fn() => $GLOBALS['wp_filter']['masteriyo_new_user_course'] = (object)['callbacks'=>[10=>[['function'=>fn()=>null]]]],
] as $case => $change) {
    firstPurchase();
    $wp_filter = [];
    $change();
    do_action($paidHook, 123);
    runJob();
    check(!$wpdb->writes && count($captures) === 1 && !$jobs, $case);
}
unset($wp_filter['masteriyo_new_user_course']);
firstPurchase();
$wpdb->interrupt = true;
do_action($paidHook, 123);
runJob();
do_action($paidHook, 123);
runJob();
check($wpdb->writes === 1 && !$wpdb->promotions && $wpdb->rows[0]->status === 'inactive'
    && !$wpdb->rows[0]->marker && count($captures) === 1, 'unmarked interrupted insert stays inactive on replay');
firstPurchase();
$permission = false;
do_action($paidHook, 123);
runJob();
check($wpdb->writes === 1 && count($captures) === 1 && !masteriyo_can_start_course($course, 78),
    'pending proof withholds access and receipt');
$permission = true;
$accepted = false;
do_action('woocommerce_order_action_vgpc_check_course', $order);
runJob();
do_action($paidHook, 123);
runJob();
check($wpdb->writes === 1 && count($captures) === 2 && PaystackAttempt::read($order)['course_receipt']['state'] === 'claimed',
    'correlated recovery and uncertain mail never retried');
$record = PaystackAttempt::read($order);
$end = $record['course_activations'][51]['proposed_start'] + $record['course_lines'][51]['duration_seconds'];
$accessTime = $end - 1;
check(masteriyo_can_start_course($course, 78), 'access through final purchased second');
$accessTime = $end;
check(!masteriyo_can_start_course($course, 78), 'exclusive frozen expiry');
$wpdb->rows = [];
check(masteriyo_can_start_course($course, 78), 'no marker preserves independent access');
$can = false;
check(!masteriyo_can_start_course($course, 78), 'never elevate native denial');
unset($accessTime);
echo "Paid course worker, refund exclusion and receipt checks passed.\n";
