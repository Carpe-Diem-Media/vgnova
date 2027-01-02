<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Commerce\PaystackAttempt as Attempt;
use Voelgoed\PlatformCore\Commerce\DuplicateConfirmation;

require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/PaystackAttempt.php';
require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/CoursePurchaseProvenance.php';
require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Plugin.php';

function do_action($name, ...$args) { foreach ($GLOBALS['filters'][$name] ?? [] as $fn) { $fn(...$args); } }

function check(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

function rejected(callable $work): void
{
    try {
        $work();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException('Expected a closed gate');
}

final class OrderLock
{
    public static bool $available = true;
    public static bool $loseAfterSave = false;
    public static int $saves = 0;
    public static $file = null;
    public static function lock_order(int $id, int $timeout = 0): bool
    {
        return self::$available && (!self::$file || flock(self::$file, LOCK_EX | LOCK_NB));
    }
}
class_alias(OrderLock::class, 'Automattic\WooCommerce\StoreApi\Utilities\OrderController');

final class Line
{
    public int $quantity = 2;
    public int $id = 51;
    public function get_id() { return $this->id; }
    public function get_product_id() { return 42; }
    public int $variation = 0;
    public function get_variation_id() { return $this->variation; }
    public function get_quantity() { return $this->quantity; }
    public function get_total() { return '50'; }
    public function get_total_tax() { return '0'; }
}

final class WC_Order
{
    public array $meta = [];
    public array $persistedMeta = [];
    public string $status = 'pending';
    public string $transaction = '';
    public string $method = 'paystack';
    public string $total = '50.00';
    public string $cartHash = 'original-cart';
    public function has_cart_hash($hash) { return $this->cartHash !== '' && hash_equals($this->cartHash, $hash); }
    public int $customer = 0;
    public int $paid = 0;
    public int $stock = 10;
    public Line $line;
    public array $extraLines = [];
    public array $refunds = [];
    public function __construct() { $this->line = new Line(); }
    public int $id = 123;
    public function get_id() { return $this->id; }
    public function update_status($status, $note) { $this->status = $status; }
    public function get_data_store() { return $this; }
    public function get_current_class_name() { return Voelgoed\PlatformCore\Commerce\PaystackOrderStore::class; }
    public function get_customer_id() { return $this->customer; }
    public function get_order_key() { return 'fixture-key'; }
    public function get_billing_country() { return 'ZA'; }
    public function get_billing_state() { return ''; }
    public function get_billing_postcode() { return ''; }
    public function get_billing_city() { return ''; }
    public function set_payment_method($method) { $this->method = $method->id; }
    public function get_last_save_error() { return null; }
    public function get_user_id() { return $this->customer; }
    public string $email = 'fixture@example.invalid';
    public function get_billing_email() { return $this->email; }
    public function get_payment_method() { return $this->method; }
    public function get_items() { return array_merge([$this->line], $this->extraLines); }
    public function get_currency() { return 'ZAR'; }
    public function get_total() { return $this->total; }
    public function get_status() { return $this->status; }
    public function has_status($statuses) { return in_array($this->status, (array) $statuses, true); }
    public function needs_payment() { return $this->has_status(['pending', 'failed']); }
    public function is_paid() { return $this->status === 'processing'; }
    public function get_date_paid() { return $this->paid ? new DateTimeImmutable("2026-12-04T12:01:00Z") : null; }
    public function get_date_created() { return new DateTimeImmutable("2026-12-04T11:59:00Z"); }
    public function get_refunds() { return $this->refunds; }
    public function get_transaction_id() { return $this->transaction; }
    public function meta_exists($key) { return isset($this->meta[$key]); }
    public function get_meta($key, $single = true) {
        return $single ? ($this->meta[$key] ?? '') : (isset($this->meta[$key]) ? [(object) ['value' => $this->meta[$key]]] : []);
    }
    public function update_meta_data($key, $value) { $this->meta[$key] = $value; }
    public function save_meta_data() {
        OrderLock::$saves++;
        $this->persistedMeta = $this->meta;
        if (OrderLock::$loseAfterSave) OrderLock::$available = false;
        if (OrderLock::$file) {
            ftruncate(OrderLock::$file, 0);
            rewind(OrderLock::$file);
            fwrite(OrderLock::$file, serialize($this->meta));
            fflush(OrderLock::$file);
        }
    }
    public function read_meta_data($force) {
        if (OrderLock::$file) {
            rewind(OrderLock::$file);
            $this->meta = unserialize(stream_get_contents(OrderLock::$file), ['allowed_classes' => false]);
        }
    }
    public function save() { $this->save_meta_data(); }
    public function add_order_note(...$args) {}
    public function payment_complete($ref) {
        $this->paid++;
        $this->stock -= 2;
        $this->status = 'processing';
        $this->transaction = $ref;
        do_action('woocommerce_payment_complete', $this->id, $ref);
    }
}

final class WC_Order_Refund { public function get_parent_id() { return 123; } }
final class WC_Order_Item_Product
{
    public function __construct(private int $orderId) {}
    public function get_id(): int { return 0; }
    public function get_order_id(): int { return $this->orderId; }
}
function wc_get_order($id) {
    return match ($id) {
        123 => $GLOBALS['order'],
        124 => new WC_Order_Refund(),
        125 => $GLOBALS['prior'] ?? $GLOBALS['renewal'] ?? false,
        126 => $GLOBALS['renewal'] ?? false,
        default => false,
    };
}
function issue(string $ref): array
{
    global $order;
    Attempt::canIssue($order, 'merchant', 'test');
    $order->update_meta_data('_paystack_txn_ref', $ref);
    $data = ['reference' => $ref, 'status' => 'success', 'domain' => 'test', 'id' => 71, 'amount' => 5000, 'currency' => 'ZAR'];
    Attempt::issue($order, 'merchant', 'test', $data);
    return $data;
}

$ref = '123_111';
$confirm = static fn(array $data) => Attempt::confirm('123_111', 'merchant', 'test', $data);
foreach (['amount' => [4999, 5001, '5000'], 'currency' => ['USD'], 'domain' => ['live'],
    'reference' => ['123_999'], 'id' => [0, null], 'status' => ['failed', 'pending', 'abandoned', null]] as $key => $values) {
    foreach ($values as $value) {
        $order = new WC_Order();
        $data = issue($ref);
        $data[$key] = $value;
        rejected(fn() => $confirm($data));
        check($order->paid === 0 && $order->stock === 10, 'Invalid evidence caused effects');
    }
}
foreach (['line','quantity','customer','method','total','cancelled','merchant','unissued'] as $case) {
    $order = new WC_Order();
    $data = issue($ref);
    match ($case) {
        'line' => $order->line->id++,
        'quantity' => $order->line->quantity++,
        'customer' => $order->customer++,
        'method' => $order->method = 'other',
        'total' => $order->total = '50.001',
        'cancelled' => $order->status = 'cancelled',
        'unissued' => $order->meta = [],
        default => null,
    };
    rejected(fn() => Attempt::confirm($ref, $case === 'merchant' ? 'other' : 'merchant', 'test', $data));
}
$order = new WC_Order();
$data = issue($ref);
rejected(fn() => issue('123_222'));
rejected(fn() => $confirm(['status' => 'pending'] + $data));
rejected(fn() => $confirm(['id' => 72] + $data));
rejected(fn() => $confirm($data)); // conflict is sticky
$order = new WC_Order();
$data = issue($ref);
rejected(fn() => $confirm(['status' => 'failed'] + $data));
$next = issue('123_222');
rejected(fn() => $confirm($data));
OrderLock::$available = false;
rejected(fn() => Attempt::confirm('123_222', 'merchant', 'test', $next));
OrderLock::$available = true;
Attempt::confirm('123_222', 'merchant', 'test', $next);
rejected(fn() => Attempt::confirm('123_222', 'merchant', 'test', $next)); // interrupted apply
$order->status = 'processing';
$order->transaction = '123_222';
Attempt::paid(123, '123_222');
try {
    Attempt::confirm('123_222', 'merchant', 'test', $next);
    throw new RuntimeException('Duplicate advanced');
} catch (DuplicateConfirmation) {
}
rejected(fn() => Attempt::confirm('123_222', 'merchant', 'test', ['id' => 72] + $next));

$order = new WC_Order();
$order->customer = 78;
issue('123_111');
$record = $order->meta['_vgpc_paystack_v1'];
$frozen = \Voelgoed\PlatformCore\Commerce\CoursePurchaseProvenance::capture(
    ['product_id' => 42, 'variation_id' => 0, 'course_id' => 56, 'terms_revision' => 'rev-1', 'duration_seconds' => 3600],
    42, 0, 78, '2026-12-04T12:00:00Z'
);
$record['course_lines'] = [51 => $frozen];
$order->meta['_vgpc_paystack_v1'] = $record;
check(Attempt::read($order) === $record, 'valid frozen course map');
foreach ([[], [52 => $frozen], ['051' => $frozen], [51 => array_replace($frozen, ['beneficiary_user_id' => 79])], [51 => array_replace($frozen, ['product_id' => 99])]] as $invalid) {
    $order->meta['_vgpc_paystack_v1']['course_lines'] = $invalid;
    rejected(fn() => Attempt::read($order));
}
$order = new WC_Order();
$order->customer = 78;
$snapshot = Attempt::snapshot($order, 'merchant', 'test');
$context = ['snapshot' => $snapshot, 'previous' => [], 'course_lines' => [51 => $frozen]];
$order->update_meta_data('_paystack_txn_ref', '123_111');
$body = ['reference' => '123_111', 'amount' => 5000, 'currency' => 'ZAR'];
$order->customer = 79;
rejected(fn() => Attempt::issue($order, 'merchant', 'test', $body, $context));
$order->customer = 78;
$order->total = '51.00';
rejected(fn() => Attempt::issue($order, 'merchant', 'test', $body, $context));
$order->total = '50.00';
rejected(fn() => Attempt::issue($order, 'merchant', 'test', $body, array_replace($context, ['course_lines' => [52 => $frozen]])));
check(!isset($order->meta['_vgpc_paystack_v1']), 'conflicting candidates cannot create evidence');
Attempt::issue($order, 'merchant', 'test', $body, $context);
$record = Attempt::read($order);
check($record['course_lines'] === [51 => $frozen], 'first issue persists frozen evidence');
rejected(fn() => Attempt::issue($order, 'merchant', 'test', $body));
rejected(fn() => Attempt::confirm('123_111', 'merchant', 'test', ['id' => 71, 'reference' => '123_111', 'amount' => 5000, 'currency' => 'ZAR', 'domain' => 'test', 'status' => 'failed']));
$previous = Attempt::read($order);
$order->update_meta_data('_paystack_txn_ref', '123_222');
$body['reference'] = '123_222';
$retry = ['snapshot' => $snapshot, 'previous' => $previous, 'course_lines' => [51 => $frozen]];
rejected(fn() => Attempt::issue($order, 'merchant', 'test', $body, array_replace($retry, ['previous' => $record])));
rejected(fn() => Attempt::issue($order, 'merchant', 'test', $body, array_replace($retry, ['course_lines' => [51 => array_replace($frozen, ['terms_revision' => 'rev-2'])]])));
Attempt::issue($order, 'merchant', 'test', $body, $retry);
check(Attempt::read($order)['course_lines'] === [51 => $frozen], 'retry preserves frozen evidence');
$confirmation = ['id' => 71, 'reference' => '123_222', 'amount' => 5000, 'currency' => 'ZAR', 'domain' => 'test', 'status' => 'success'];
rejected(fn() => Attempt::confirm('123_111', 'merchant', 'test', array_replace($confirmation, ['reference' => '123_111'])));
check(Attempt::read($order)['course_lines'] === [51 => $frozen] && !$order->paid, 'stale confirmation preserves course evidence and effects');
Attempt::confirm('123_222', 'merchant', 'test', $confirmation);
rejected(fn() => Attempt::confirm('123_222', 'merchant', 'test', $confirmation));
$order->status = 'processing';
$order->transaction = '123_222';
Attempt::paid(123, '123_222');
try { Attempt::confirm('123_222', 'merchant', 'test', $confirmation); throw new RuntimeException('Duplicate advanced'); } catch (DuplicateConfirmation) {}
check(Attempt::read($order)['course_lines'] === [51 => $frozen], 'duplicate confirmation preserves course evidence');

// Independent first-issuance contenders cannot replace one another's evidence.
$order = new WC_Order();
$order->customer = 78;
$snapshot = Attempt::snapshot($order, 'merchant', 'test');
$path = tempnam(sys_get_temp_dir(), 'vgpc-course-race-');
file_put_contents($path, serialize([]));
$children = [];
foreach ([1, 2] as $worker) {
    [$parent, $child] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    $pid = pcntl_fork();
    check($pid >= 0, 'fork course contender');
    if ($pid === 0) {
        OrderLock::$file = fopen($path, 'r+');
        fread($child, 1);
        try {
            $locked = Attempt::locked(123);
            Attempt::canIssue($locked, 'merchant', 'test');
            $ref = '123_' . (300 + $worker);
            $locked->update_meta_data('_paystack_txn_ref', $ref);
            $locked->save_meta_data();
            $context = ['snapshot' => $snapshot, 'previous' => [], 'course_lines' => [51 => array_replace($frozen, ['terms_revision' => 'worker-' . $worker])]];
            Attempt::issue($locked, 'merchant', 'test', ['reference' => $ref, 'amount' => 5000, 'currency' => 'ZAR'], $context);
            file_put_contents($path . '.transport', $ref . "\n", FILE_APPEND | LOCK_EX);
            exit(0);
        } catch (DomainException) { exit(1); }
    }
    $children[$pid] = $parent;
}
foreach ($children as $socket) { fwrite($socket, 'x'); }
$wins = 0;
foreach ($children as $pid => $socket) { pcntl_waitpid($pid, $status); $wins += pcntl_wexitstatus($status) === 0 ? 1 : 0; fclose($socket); }
$persisted = unserialize(file_get_contents($path), ['allowed_classes' => false]);
check($wins === 1 && count($persisted['_vgpc_paystack_v1']['attempts']) === 1
    && count(file($path . '.transport')) === 1
    && $persisted['_paystack_txn_ref'] === array_key_last($persisted['_vgpc_paystack_v1']['attempts']), 'one course issuance wins contention');
unlink($path . '.transport');
unlink($path);

// Two independent workers contend on one persisted attempt, with no WordPress or network.
$order = new WC_Order();
$data = issue($ref);
$path = tempnam(sys_get_temp_dir(), 'vgpc-race-');
file_put_contents($path, serialize($order->meta));
$children = [];
foreach ([1, 2] as $worker) {
    [$parent, $child] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    $pid = pcntl_fork();
    check($pid >= 0, 'fork');
    if ($pid === 0) {
        OrderLock::$file = fopen($path, 'r+');
        fread($child, 1);
        try {
            $confirm($data);
            file_put_contents($path . '.effects', 'paid', FILE_APPEND | LOCK_EX);
            exit(0);
        } catch (DomainException) {
            exit(1);
        }
    }
    $children[$pid] = $parent;
}
foreach ($children as $socket) {
    fwrite($socket, 'x');
}
$results = [];
foreach ($children as $pid => $socket) {
    pcntl_waitpid($pid, $status);
    check(pcntl_wifexited($status), 'worker crashed');
    $results[] = pcntl_wexitstatus($status);
}
sort($results);
check($results === [0, 1] && file_get_contents($path . '.effects') === 'paid', 'Multiple concurrent claims');
unlink($path . '.effects');
unlink($path);
echo "Paystack binding, recovery and concurrent claim checks passed.\n";

require __DIR__ . '/paystack-gateway-fixture.php';

// Woo saves refund lines through the same product-item hook as new order lines.
Attempt::register();
if (($membershipPid = pcntl_fork()) === 0) {
    require __DIR__ . "/paystack-membership-tests.php";
    exit(0);
}
check($membershipPid > 0 && pcntl_waitpid($membershipPid, $membershipStatus) === $membershipPid
    && pcntl_wifexited($membershipStatus) && pcntl_wexitstatus($membershipStatus) === 0, "Membership fixture failed");
$order = new WC_Order();
issue('123_333');
apply_filters('woocommerce_before_order_item_object_save', new WC_Order_Item_Product(124));
try {
    apply_filters('woocommerce_before_order_item_object_save', new WC_Order_Item_Product(123));
    throw new RuntimeException('Issued order accepted a new line');
} catch (EndOfRequest $end) {
    check($end->getMessage() === 'blocked', 'Issued order line protection');
}
echo "Refund lines accepted and issued order lines protected.\n";

// Receipt evidence is inactive: the claim records only a single possible handoff.
function paidReceiptOrder(array $frozen): WC_Order
{
    $order = new WC_Order();
    $order->customer = 78;
    $order->status = 'processing';
    $order->paid = 1;
    $order->transaction = '123_222';
    $order->meta['_paystack_txn_ref'] = '123_222';
    $order->meta['_vgpc_paystack_v1'] = [
        'snapshot' => Attempt::persistedSnapshot($order, 'merchant', 'test'),
        'attempts' => ['123_222' => ['state' => 'paid', 'transaction' => 71]],
        'course_lines' => [51 => $frozen],
    ];
    return $order;
}
$order = paidReceiptOrder($frozen);
$initial = $order->meta['_vgpc_paystack_v1'];
$claim = Attempt::claimCourseReceipt(123, 78, '123_222');
rejected(fn() => Attempt::claimCourseReceipt(123, 78, '123_222')); // interruption after claim
rejected(fn() => Attempt::acceptCourseReceipt(123, 78, '123_222', str_repeat('0', 32)));
rejected(fn() => Attempt::acceptCourseReceipt(123, 78, '123_111', $claim));
$order->refunds = [new stdClass()];
rejected(fn() => Attempt::acceptCourseReceipt(123, 78, '123_222', $claim));
$order->refunds = [];
Attempt::acceptCourseReceipt(123, 78, '123_222', $claim);
rejected(fn() => Attempt::acceptCourseReceipt(123, 78, '123_222', $claim)); // interruption after acceptance
rejected(fn() => Attempt::claimCourseReceipt(123, 78, '123_222'));
$after = Attempt::read($order);
check($after['course_receipt']['state'] === 'accepted', 'acceptance remains terminal');
unset($after['course_receipt']);
check($after === $initial, 'receipt preserves payment and frozen evidence');
foreach (['refund', 'unpaid', 'drift', 'mixed', 'owner', 'reference'] as $case) {
    $order = paidReceiptOrder($frozen);
    if ($case === 'refund') $order->refunds = [new stdClass()];
    if ($case === 'unpaid') $order->status = 'pending';
    if ($case === 'drift') $order->total = '51.00';
    if ($case === 'mixed') {
        $extra = new Line(); $extra->id = 52; $order->extraLines = [$extra];
        $order->meta['_vgpc_paystack_v1']['snapshot'] = Attempt::persistedSnapshot($order, 'merchant', 'test');
    }
    rejected(fn() => Attempt::claimCourseReceipt(123, $case === 'owner' ? 79 : 78, $case === 'reference' ? '123_111' : '123_222'));
    check(!isset($order->meta['_vgpc_paystack_v1']['course_receipt']), 'ineligible order remains unclaimed');
}
$order = paidReceiptOrder($frozen);
$path = tempnam(sys_get_temp_dir(), 'vgpc-receipt-race-');
file_put_contents($path, serialize($order->meta));
$children = [];
foreach ([1, 2] as $worker) {
    [$parent, $child] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    $pid = pcntl_fork();
    check($pid >= 0, 'fork receipt contender');
    if ($pid === 0) {
        OrderLock::$file = fopen($path, 'r+');
        fread($child, 1);
        try {
            Attempt::claimCourseReceipt(123, 78, '123_222');
            exit(0);
        } catch (DomainException) { exit(1); }
    }
    $children[$pid] = $parent;
}
foreach ($children as $socket) fwrite($socket, 'x');
$wins = 0;
foreach ($children as $pid => $socket) {
    pcntl_waitpid($pid, $status);
    check(pcntl_wifexited($status), 'receipt worker crashed');
    $wins += pcntl_wexitstatus($status) === 0 ? 1 : 0;
    fclose($socket);
}
$persisted = unserialize(file_get_contents($path), ['allowed_classes' => false]);
check($wins === 1 && $persisted['_vgpc_paystack_v1']['course_receipt']['state'] === 'claimed', 'one receipt claim wins');
unlink($path);
echo "Course receipt claim and acceptance checks passed.\n";

// Only a fresh, correlated Masteriyo read can complete a protected intent.
$wpdb = new class {
    public string $prefix = 'wp_';
    public string $last_error = '';
    public array $rows = [];
    public function prepare($sql, ...$args) {
        check($args === ['_vgpc_activation_123_51', 78, 56], 'native line, learner and course scope');
        return $sql;
    }
    public function get_results($sql) { return $this->rows; }
};
$order = paidReceiptOrder($frozen);
$claim = Attempt::claimCourseReceipt(123, 78, '123_222');
$original = Attempt::read($order);
rejected(fn() => Attempt::beginCourseActivation(123, 52, '123_222'));
rejected(fn() => Attempt::beginCourseActivation(123, 51, '123_111'));
rejected(fn() => Attempt::confirmCourseActivation(123, 51, '123_222', 'asserted'));
OrderLock::$loseAfterSave = true;
rejected(fn() => Attempt::beginCourseActivation(123, 51, '123_222'));
OrderLock::$available = true;
OrderLock::$loseAfterSave = false;
$pending = Attempt::read($order)['course_activations'][51];
$intent = Attempt::beginCourseActivation(123, 51, '123_222');
check(!$pending['verified'] && $intent === $pending['intent'], 'recover original intent after lost lease');
$confirm = fn() => Attempt::confirmCourseActivation(123, 51, '123_222', $intent);
$native = ['id'=>'91', 'status'=>'active', 'marker'=>$intent, 'date_start'=>gmdate('Y-m-d H:i:s', $pending['proposed_start'])];
foreach ([[], [(object)$native, (object)$native], [(object)(['marker'=>'other'] + $native)],
          [(object)(['status'=>'inactive'] + $native)], [(object)(['date_start'=>'2026-12-04 12:00:00'] + $native)],
          [(object)(['date_start'=>'2999-01-01 00:00:00'] + $native)]] as $rows) {
    $wpdb->rows = $rows;
    rejected($confirm);
    check(Attempt::read($order)['course_activations'][51] === $pending, 'failed native proof stays pending');
}
$wpdb->rows = [(object)$native];
// An interrupted activation had an earlier protected start. A later edit left the marker intact.
$order->meta['_vgpc_paystack_v1']['course_activations'][51]['proposed_start'] -= 60;
rejected($confirm);
check(!Attempt::read($order)['course_activations'][51]['verified'], 'changed native start cannot extend access');
$order->meta['_vgpc_paystack_v1']['course_activations'][51] = $pending;
rejected(fn() => Attempt::confirmCourseActivation(123, 51, '123_222', str_repeat('z', 32)));
$order->refunds = [new WC_Order_Refund()];
rejected($confirm);
$order->refunds = [];
$order->meta['_vgpc_paystack_v1']['attempts']['123_222']['transaction']++;
rejected($confirm);
$order->meta['_vgpc_paystack_v1']['attempts']['123_222']['transaction']--;
OrderLock::$loseAfterSave = true;
rejected($confirm);
OrderLock::$available = true;
OrderLock::$loseAfterSave = false;
$saves = OrderLock::$saves;
$wpdb->rows = [];
$activation = $confirm();
check($activation['verified'] && $activation['started_at'] === gmdate('Y-m-d\TH:i:s\Z', $pending['proposed_start'])
    && $activation['enrolment'] === 91 && OrderLock::$saves === $saves, 'post-save replay keeps the first start');
rejected(fn() => Attempt::beginCourseActivation(123, 51, '123_222'));
$record = Attempt::read($order);
unset($record['course_activations']);
check($record === $original, 'activation preserves receipt and payment');
Attempt::acceptCourseReceipt(123, 78, '123_222', $claim);
check($confirm() === $activation, 'receipt acceptance preserves activation');

$order = paidReceiptOrder($frozen);
$second = clone $order->line;
$second->id = 52;
$order->extraLines = [$second];
$order->total = '100.00';
$order->meta['_vgpc_paystack_v1']['snapshot'] = Attempt::persistedSnapshot($order, 'merchant', 'test');
$order->meta['_vgpc_paystack_v1']['course_lines'][52] = $frozen;
$sibling = Attempt::beginCourseActivation(123, 52, '123_222');
$intent51 = Attempt::beginCourseActivation(123, 51, '123_222');
$native['marker'] = $intent51;
$native['date_start'] = gmdate('Y-m-d H:i:s', Attempt::read($order)['course_activations'][51]['proposed_start']);
$wpdb->rows = [(object)$native];
$path = tempnam(sys_get_temp_dir(), 'vgpc-activation-');
file_put_contents($path, serialize($order->meta));
$children = [];
foreach ([1, 2] as $worker) {
    [$parent, $child] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    $pid = pcntl_fork();
    check($pid >= 0, 'fork activation contender');
    if ($pid === 0) {
        OrderLock::$file = fopen($path, 'r+');
        fread($child, 1);
        $before = OrderLock::$saves;
        try {
            Attempt::confirmCourseActivation(123, 51, '123_222', $intent51);
            exit(OrderLock::$saves === $before + 1 ? 0 : 1);
        } catch (DomainException) { exit(1); }
    }
    $children[$pid] = $parent;
}
foreach ($children as $socket) fwrite($socket, 'x');
$wins = 0;
foreach ($children as $pid => $socket) {
    pcntl_waitpid($pid, $status);
    check(pcntl_wifexited($status) && pcntl_wexitstatus($status) <= 1, 'activation worker crashed');
    $wins += pcntl_wexitstatus($status) === 0 ? 1 : 0;
    fclose($socket);
}
$order->meta = unserialize(file_get_contents($path), ['allowed_classes'=>false]);
unlink($path);
$lines = Attempt::read($order)['course_activations'];
check($wins === 1 && $lines[51]['verified'] && !$lines[52]['verified'] && $lines[52]['intent'] === $sibling,
    'one activation write and untouched sibling');
echo "Protected activation and replay checks passed.\n";

require __DIR__ . '/course-first-activation-tests.php';
require __DIR__ . '/course-fulfilment-tests.php';
