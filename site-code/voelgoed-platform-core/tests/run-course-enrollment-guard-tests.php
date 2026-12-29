<?php
declare(strict_types=1);

namespace {
    class WC_Order {
        public array $record = []; public bool $broken = false; public array $items = []; public int $id = 42;
        public function get_id(): int { return $this->id; }
        public function get_customer_id(): int { return $this->id === 99 ? 78 : 0; }
        public $onRead = null;
        public function get_items(): array { if ($this->onRead) { ($this->onRead)(); } return $this->items; }
    }
    $hooks = []; $orders = []; $products = [];
    function has_action($hook, $callback) { global $hooks; return isset($hooks[$hook]) && $hooks[$hook][0] === $callback ? 10 : false; }
    function add_action($hook, $callback, $priority = 10, $accepted = 1) { global $hooks; $hooks[$hook] = [$callback, $accepted]; }
    function remove_action($hook, $callback, $priority = 10) { global $hooks; unset($hooks[$hook]); }
    function masteriyo_get_bundle_product($id) { return new class { function get_courses() { return [56]; } }; }
    function masteriyo_get_course($id) { return new class { function get_id() { return 56; } }; }
    function wc_get_logger() { return new class {
        function error($text, $args) { $GLOBALS['overlaps'][] = $args['order_id']; }
    }; }
    function wc_get_order($id) { global $orders; return $orders[$id] ?? false; }
    function wc_get_product($id) { global $products; return $products[$id] ?? false; }
    class Product {
        public function __construct(public string $type = 'simple', public array $meta = []) {}
        public function get_type(): string { return $this->type; }
        public function get_meta($key, $single) { return $this->meta[$key] ?? ''; }
    }
    class Vendor {
        public int $calls = 0; public bool $fail = false;
        public function create_user_course($id): void { $this->calls++; if ($this->fail) { throw new \RuntimeException('vendor'); } }
        public function change_order_status($id, $from, $to, $order): void {
            $this->calls++;
        }
    }
}
namespace Voelgoed\PlatformCore\Commerce {
    class PaystackAttempt {
        public static function read(\WC_Order $order): array {
            if ($order->broken) { throw new \DomainException('bad record'); }
            return $order->record;
        }
    }
    class CoursePurchaseProvenance {
        public static function readOptionalOffering(int $product, int $variation): ?array {
            if ($product === 3 || $variation === 9) { throw new \DomainException('bad terms'); }
            return $product === 2 ? ['course_id' => 1] : null;
        }
    }
    require __DIR__ . '/../../../voelgoed-platform-core/includes/Commerce/CourseEnrollmentGuard.php';
    class Item {
        public function __construct(private int $id, private int $product, private int $variation = 0) {}
        public function get_id(): int { return $this->id; }
        public function get_product_id(string $context): int { return $this->product; }
        public function get_variation_id(string $context): int { return $this->variation; }
        public function get_meta(string $key, bool $single) { return ''; }
    }
    function check(array $expected, array $actual): void {
        if ($expected !== $actual) { throw new \RuntimeException('Unexpected withheld lines: ' . var_export($actual, true)); }
    }
    $order = new \WC_Order();
    $items = [10 => new Item(10, 1), 11 => new Item(11, 2), 12 => new Item(12, 3), 13 => new Item(13, 1, 9)];
    check([11 => true, 12 => true, 13 => true], CourseEnrollmentGuard::withheld($order, $items));
    $order->record = ['course_lines' => [10 => ['frozen' => true]]];
    check([10 => true], CourseEnrollmentGuard::withheld($order, $items));
    $order->record = ['snapshot' => []];
    check([], CourseEnrollmentGuard::withheld($order, $items));
    $order->broken = true;
    check([10 => true, 11 => true, 12 => true, 13 => true], CourseEnrollmentGuard::withheld($order, $items));
    check([], CourseEnrollmentGuard::withheld($order, []));
    $vendor = new \Vendor();
    foreach (['woocommerce_new_order', 'woocommerce_update_order'] as $hook) { \add_action($hook, [$vendor, 'create_user_course']); }
    \add_action('woocommerce_order_status_changed', [$vendor, 'change_order_status']);
    $guard = CourseEnrollmentGuard::install($vendor);
    $stored = new \WC_Order(); $staged = new \WC_Order();
    $GLOBALS['orders'][42] = $stored;
    $GLOBALS['products'][1] = new \Product();
    $GLOBALS['products'][2] = new \Product();
    $stored->items = [10 => new Item(10, 1)]; $staged->items = $stored->items;
    $guard->create_user_course(42, $staged);
    if ($vendor->calls !== 1) { throw new \RuntimeException('ordinary writer was not delegated'); }
    $staged->items[11] = new Item(11, 2);
    $guard->create_user_course(42, $staged);
    $guard->change_order_status(42, 'pending', 'completed', $staged);
    if ($vendor->calls !== 1) { throw new \RuntimeException('managed staged line reached writer'); }
    $stored->items = $staged->items;
    $stored->record = $staged->record = ['course_lines' => [11 => ['frozen' => true]]];
    unset($GLOBALS['products'][1]);
    $guard->create_user_course(42, $staged);
    $guard->change_order_status(42, 'processing', 'completed', $staged);
    if ($vendor->calls !== 1) { throw new \RuntimeException('deleted sibling released the managed course'); }
    $stored->record = $staged->record = [];
    $GLOBALS['products'][1] = new \Product();
    $stored->items = $staged->items; $staged->items = [10 => new Item(10, 1)];
    $guard->create_user_course(42, $staged);
    if ($vendor->calls !== 1) { throw new \RuntimeException('stored managed line reached writer'); }
    $GLOBALS['products'][1] = new \Product('simple', ['_masteriyo_course_id' => 7]);
    try { $guard->create_user_course(42, $staged); throw new \RuntimeException('mixed learning accepted'); } catch (\DomainException $e) {}
    $stored->record = ['snapshot' => []]; $staged->record = ['snapshot' => []];
    $guard->create_user_course(42, $staged);
    if ($vendor->calls !== 2) { throw new \RuntimeException('historical writer not delegated'); }
    $vendor->fail = true;
    try { $guard->create_user_course(42, $staged); throw new \RuntimeException('vendor exception lost'); } catch (\RuntimeException $e) { if ($e->getMessage() !== 'vendor') { throw $e; } }
    $vendor->fail = false; $guard->change_order_status(42, 'pending', 'completed', $staged);
    if ($vendor->calls !== 4) { throw new \RuntimeException('state leaked after exception'); }
    $stored->record = []; $staged->record = [];
    $stored->items = [11 => new Item(11, 2)]; $staged->items = $stored->items;
    $reads = 0;
    $stored->onRead = function () use (&$reads, $staged): void { $reads = count($staged->get_items()); };
    $guard->create_user_course(42, $staged);
    if ($reads !== 1 || $vendor->calls !== 4) { throw new \RuntimeException('reentrant read changed'); }
    $stored->onRead = null;
    $stored->broken = true;
    $guard->create_user_course(42, $staged);
    if ($vendor->calls !== 4) { throw new \RuntimeException('broken record reached writer'); }
    try { $guard->create_user_course(42, null); throw new \RuntimeException('missing save object accepted'); } catch (\DomainException $e) {}
    try { CourseEnrollmentGuard::install($vendor); throw new \RuntimeException('missing vendor hook accepted'); } catch (\DomainException $e) {}
    // A separate native bundle reaches the same pair before changing the enrolment.
    $wpdb = new class {
        public $prefix = 'wp_', $last_error = '', $owned = 907, $held = false;
        function prepare($sql, ...$args) {
            if (str_contains($sql, 'user_items') && $args !== [78,56]) throw new RuntimeException('wrong pair');
            return $sql;
        }
        function get_var($sql) {
            if (str_contains($sql, 'GET_LOCK')) return (int) ($this->held = true);
            if (str_contains($sql, 'RELEASE_LOCK')) { $this->held = false; return 1; }
            return $this->owned;
        }
    };
    $bundle = new \WC_Order();
    $bundle->id = 99;
    $bundle->items = [55=>new Item(55, 5)];
    $GLOBALS['products'][5] = new \Product('mto_course_bundle', ['_masteriyo_course_bundle_id'=>80]);
    $guard->change_order_status(99, 'completed', 'refunded', $bundle);
    if ($vendor->calls !== 4 || $overlaps !== [99] || $wpdb->held || isset($hooks['masteriyo_user_course_object_query_args'])) {
        throw new \RuntimeException('bundle refund reached a managed row or leaked its guard');
    }
    $wpdb->owned = null;
    $guard->change_order_status(99, 'completed', 'refunded', $bundle);
    if ($vendor->calls !== 5 || $wpdb->held) throw new \RuntimeException('independent bundle refund blocked');
    echo "Course enrollment guard: PASS\n";
}
