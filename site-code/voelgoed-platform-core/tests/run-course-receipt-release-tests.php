<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Commerce\CourseReceiptGuard as Guard;
use Voelgoed\PlatformCore\Commerce\CourseReceiptRelease as Release;
use Voelgoed\PlatformCore\Commerce\CoursePurchaseProvenance as Provenance;
use Voelgoed\PlatformCore\Commerce\PaystackAttempt as Attempt;

require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/CourseReceiptRelease.php';
class OrderController { public static function lock_order($id, $timeout) { return true; } }
class_alias(OrderController::class, 'Automattic\WooCommerce\StoreApi\Utilities\OrderController');
class Line {
    function __construct(public int $id = 51) {}
    function get_id() { return $this->id; } function get_product_id() { return 42; } function get_variation_id() { return 0; }
    function get_quantity() { return 1; } function get_total() { return '50'; } function get_total_tax() { return '0'; }
}
class WC_Order {
    public array $meta = []; public array $refunds = []; public bool $mixed = false; public string $status = 'processing';
    function get_id() { return 123; } function get_payment_method() { return 'paystack'; }
    function get_data_store() { return $this; } function get_current_class_name() { return Voelgoed\PlatformCore\Commerce\PaystackOrderStore::class; }
    function read_meta_data($refresh) {} function get_meta($key, $single = true) { $v = $this->meta[$key] ?? null; return $single ? $v : ($v === null ? [] : [(object)['value' => $v]]); }
    function update_meta_data($k, $v) { $this->meta[$k] = $v; } function save_meta_data() {}
    function get_total() { return '50'; } function get_currency() { return 'ZAR'; } function get_items() { return $this->mixed ? [new Line(), new Line(52)] : [new Line()]; }
    function get_customer_id() { return 78; } function get_billing_email() { return 'learner@example.invalid'; }
    function get_transaction_id() { return '123_222'; } function is_paid() { return $this->status === 'processing'; }
    function get_refunds() { return $this->refunds; } function has_status($s) { return in_array($this->status, (array)$s, true); }
    function get_date_created() { return new DateTimeImmutable('2026-01-01 00:00:00 UTC'); }
    function get_date_paid() { return new DateTimeImmutable('2026-01-01 00:01:00 UTC'); }
}
function wc_get_order($id) { return $GLOBALS['order']; }
function wc_format_decimal($v, $n) { return $v; } function wc_get_price_decimals() { return 2; }
function get_userdata($id) { return (object)['user_email' => $GLOBALS['address']]; } function is_email($s) { return filter_var($s, FILTER_VALIDATE_EMAIL); }
$GLOBALS['hooks'] = [];
function add_filter($name, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][$name][$priority][] = $cb; }
function add_action(...$args) { add_filter(...$args); }
function remove_filter($name, $cb, $priority = 10) { foreach ($GLOBALS['hooks'][$name][$priority] ?? [] as $i => $item) if ($item === $cb) unset($GLOBALS['hooks'][$name][$priority][$i]); }
function remove_action(...$args) { remove_filter(...$args); }
function apply_filters($name, $v, ...$args) { $hooks = $GLOBALS['hooks'][$name] ?? []; ksort($hooks); foreach ($hooks as $items) foreach ($items as $cb) $v = $cb($v, ...$args); return $v; }
function do_action($name, ...$args) { $hooks = $GLOBALS['hooks'][$name] ?? []; ksort($hooks); foreach ($hooks as $items) foreach ($items as $cb) $cb(...$args); }
class WC_Email {
    public string $enabled = 'yes'; public string $id = 'customer_processing_order';
    function trigger($id, $order) {
        if (!apply_filters('woocommerce_email_enabled_' . $this->id, $this->enabled === 'yes', $order, $this)) return;
        $contentType = static fn() => 'text/html';
        add_filter('wp_mail_content_type', $contentType);
        $callback = apply_filters('woocommerce_mail_callback', $GLOBALS['callback'], $this);
        $args = apply_filters('woocommerce_mail_callback_params', [$order->get_billing_email(), 'subject', 'message', 'Content-Type: text/html', []], $this);
        $callback(...$args);
        remove_filter('wp_mail_content_type', $contentType);
    }
}
class WooFixture { public $email; function __construct() { $this->email = new WC_Email(); } function mailer() { return $this; } function get_emails() { return ['WC_Email_Customer_Processing_Order' => $this->email]; } }
function WC() { return $GLOBALS['woo']; }
class MailerFixture {
    public bool $cc = false, $cleared = false;
    function clearAllRecipients() { $this->cleared = true; }
    function getToAddresses() { return [[$GLOBALS['address'], '']]; } function getCcAddresses() { return $this->cc ? [['other@example.invalid', '']] : []; }
    function getBccAddresses() { return []; } function getAttachments() { return []; } function getCustomHeaders() { return []; }
}
function wp_mail($to, $subject, $message, $headers, $attachments) {
    $args = apply_filters('wp_mail', compact('to', 'subject', 'message', 'headers', 'attachments'));
    if (apply_filters('pre_wp_mail', null, $args) === false) return false;
    $mailer = new MailerFixture();
    do_action('phpmailer_init', $mailer);
    if ($mailer->cleared) return true; // FluentSMTP simulator can report success after a veto.
    $GLOBALS['sends']++;
    return $GLOBALS['mailResult'];
}
function check(bool $ok, string $message) { if (!$ok) throw new RuntimeException($message); }
function setupReceipt(): void {
    $GLOBALS['hooks'] = []; $GLOBALS['woo'] = new WooFixture(); $GLOBALS['order'] = new WC_Order();
    $GLOBALS['address'] = 'learner@example.invalid'; $GLOBALS['callback'] = 'wp_mail'; $GLOBALS['sends'] = 0; $GLOBALS['mailResult'] = true;
    $order = $GLOBALS['order']; $order->meta['_paystack_txn_ref'] = '123_222';
    $frozen = Provenance::capture(['product_id'=>42, 'variation_id'=>0, 'course_id'=>56, 'terms_revision'=>'r1', 'duration_seconds'=>3600], 42, 0, 78, '2026-01-01T00:00:30Z');
    $order->meta['_vgpc_paystack_v1'] = ['snapshot'=>Attempt::persistedSnapshot($order, 'merchant', 'test'), 'attempts'=>['123_222'=>['state'=>'paid', 'transaction'=>71]], 'course_lines'=>[51=>$frozen], 'course_activations'=>[51=>['order'=>123, 'line'=>51, 'beneficiary'=>78, 'course'=>56, 'reference'=>'123_222', 'transaction'=>71, 'intent'=>str_repeat('a', 32), 'proposed_start'=>1767225660, 'verified'=>true, 'enrolment'=>9, 'started_at'=>'2026-01-01T00:01:00Z']]];
    Guard::register();
}
$send = fn() => Release::send(123, 78, '123_222');
setupReceipt(); check($send(), 'eligible receipt'); check($GLOBALS['sends'] === 1 && $GLOBALS['order']->meta['_vgpc_paystack_v1']['course_receipt']['state'] === 'accepted', 'one accepted handoff'); check(!$send() && $GLOBALS['sends'] === 1, 'no retry');
foreach (['unverified', 'refund', 'email', 'disabled', 'callback', 'cc', 'attachment', 'wp_mail', 'late-refund', 'mixed', 'late-cc'] as $case) {
    setupReceipt();
    switch ($case) {
        case 'unverified': unset($GLOBALS['order']->meta['_vgpc_paystack_v1']['course_activations']); break;
        case 'refund': $GLOBALS['order']->refunds = [new stdClass()]; break;
        case 'email': $GLOBALS['address'] = 'other@example.invalid'; break;
        case 'disabled': $GLOBALS['woo']->email->enabled = 'no'; break;
        case 'callback': $GLOBALS['callback'] = 'custom_mail'; break;
        case 'cc': add_filter('woocommerce_mail_callback_params', function ($a) { $a[3] .= "\r\nCc: other@example.invalid"; return $a; }, PHP_INT_MAX); break;
        case 'attachment': add_filter('woocommerce_mail_callback_params', function ($a) { $a[4] = ['/tmp/secret']; return $a; }, PHP_INT_MAX); break;
        case 'mixed': $GLOBALS['order']->mixed = true; $GLOBALS['order']->meta['_vgpc_paystack_v1']['snapshot'] = Attempt::persistedSnapshot($GLOBALS['order'], 'merchant', 'test'); break;
        case 'late-cc': add_action('phpmailer_init', function ($mailer) { $mailer->cc = true; }, 999); break;
        case 'late-refund': add_filter('woocommerce_mail_callback_params', function ($a) { $GLOBALS['order']->refunds = [new stdClass()]; return $a; }, 10); break;
        case 'wp_mail': add_filter('wp_mail', function ($a) { $a['to'] .= ', other@example.invalid'; return $a; }, 999); break;
    }
    check(!$send() && $GLOBALS['sends'] === 0, "$case must not send");
    check(apply_filters('wp_mail_content_type', 'text/plain') === 'text/plain', 'Woo restored ordinary mail defaults');
    if ($case === 'late-cc') {
        check(Attempt::read($GLOBALS['order'])['course_receipt']['state'] === 'claimed' && !$send(),
            'late veto overrides simulator success and prevents automatic retry');
    }
    if ($case === 'cc') {
        check(wp_mail('ordinary@example.invalid', 'ordinary', 'body', '', []), 'ordinary mail after veto');
    }
    if ($case !== 'mixed') check(Guard::enabled(true, $GLOBALS['order'], $GLOBALS['woo']->email) === false, "$case retains ordinary guard");
    else check(Guard::enabled(true, $GLOBALS['order'], $GLOBALS['woo']->email) === true, "mixed basket keeps ordinary receipt");
}
setupReceipt(); $GLOBALS['mailResult'] = false; check(!$send() && $GLOBALS['sends'] === 1 && $GLOBALS['order']->meta['_vgpc_paystack_v1']['course_receipt']['state'] === 'claimed', 'ambiguous handoff remains claimed'); check(!$send() && $GLOBALS['sends'] === 1, 'ambiguous handoff has no retry');
echo "Course receipt release tests passed.\n";
