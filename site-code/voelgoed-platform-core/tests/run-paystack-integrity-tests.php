<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Commerce\PaystackAttempt as Attempt;
use Voelgoed\PlatformCore\Commerce\DuplicateConfirmation;

require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/PaystackAttempt.php';
require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Plugin.php';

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
    public static $file = null;
    public static function lock_order(int $id, int $timeout): bool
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
    public function get_variation_id() { return 0; }
    public function get_quantity() { return $this->quantity; }
    public function get_total() { return '50'; }
    public function get_total_tax() { return '0'; }
}

final class WC_Order
{
    public array $meta = [];
    public string $status = 'pending';
    public string $transaction = '';
    public string $method = 'paystack';
    public string $total = '50.00';
    public int $customer = 0;
    public int $paid = 0;
    public int $stock = 10;
    public Line $line;
    public function __construct() { $this->line = new Line(); }
    public function get_id() { return 123; }
    public function get_data_store() { return $this; }
    public function get_current_class_name() { return Voelgoed\PlatformCore\Commerce\PaystackOrderStore::class; }
    public function get_customer_id() { return $this->customer; }
    public function get_user_id() { return $this->customer; }
    public function get_billing_email() { return 'fixture@example.invalid'; }
    public function get_payment_method() { return $this->method; }
    public function get_items() { return [$this->line]; }
    public function get_currency() { return 'ZAR'; }
    public function get_total() { return $this->total; }
    public function get_status() { return $this->status; }
    public function has_status($statuses) { return in_array($this->status, (array) $statuses, true); }
    public function needs_payment() { return $this->has_status(['pending', 'failed']); }
    public function is_paid() { return $this->status === 'processing'; }
    public function get_date_paid() { return $this->paid ?: null; }
    public function get_transaction_id() { return $this->transaction; }
    public function meta_exists($key) { return isset($this->meta[$key]); }
    public function get_meta($key, $single = true) {
        return $single ? ($this->meta[$key] ?? '') : (isset($this->meta[$key]) ? [(object) ['value' => $this->meta[$key]]] : []);
    }
    public function update_meta_data($key, $value) { $this->meta[$key] = $value; }
    public function save_meta_data() {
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
        apply_filters('woocommerce_payment_complete', 123, $ref);
    }
}

final class WC_Order_Refund {}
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
