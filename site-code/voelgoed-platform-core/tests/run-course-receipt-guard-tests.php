<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce {
    final class PaystackAttempt {
        public static function read(\WC_Order $order): array {
            if ($order->invalid) { throw new \DomainException('invalid record'); }
            return $order->record;
        }
    }
    require __DIR__ . '/../../../voelgoed-platform-core/includes/Commerce/CourseCheckout.php';
}
namespace {
    final class Item {
        public function __construct(private int $id, private int $product) {}
        public function get_id(): int { return $this->id; }
        public function get_product_id(string $context): int { return $this->product; }
        public function get_variation_id(string $context): int { return 0; }
    }
    class WC_Order {
        public function __construct(public array $items, public array $record = [], public bool $invalid = false) {}
        public function get_id(): int { return 42; }
        public function get_items(): array { return $this->items; }
    }
    $hooks = [];
    function add_filter($hook, $callback, $priority, $args): void {
        global $hooks;
        $hooks[$hook] = [$callback, $priority, $args];
    }
    require __DIR__ . '/../../../voelgoed-platform-core/includes/Commerce/CourseReceiptGuard.php';
    use Voelgoed\PlatformCore\Commerce\CourseReceiptGuard;
    function check(bool $condition, string $name): void {
        if (!$condition) { throw new \RuntimeException($name); }
    }
    CourseReceiptGuard::register();
    check(count($hooks) === 2, 'only two hooks');
    $course = new Item(11, 1); $second = new Item(12, 1); $ordinary = new Item(12, 2);
    $record = ['snapshot' => ['lines' => [11 => [], 12 => []]], 'course_lines' => [11 => [], 12 => []]];
    foreach (['woocommerce_email_enabled_customer_processing_order', 'woocommerce_email_enabled_customer_completed_order'] as $hook) {
        check(isset($hooks[$hook]) && $hooks[$hook][1] === 10 && $hooks[$hook][2] === 3, 'hook registration');
        $filter = $hooks[$hook][0];
        $apply = static fn($enabled, $order) => $filter($enabled, $order, new \stdClass());
        check($apply(true, new WC_Order([$course, $second], $record)) === false, 'frozen course-only');
        $mixed = $record; unset($mixed['course_lines'][12]);
        check($apply(true, new WC_Order([$course, $ordinary], $mixed)) === true, 'frozen mixed');
        check($apply(false, new WC_Order([$ordinary])) === false, 'disabled setting');
        check($apply(true, new WC_Order([$course], ['snapshot' => [], 'attempts' => [1]])) === true, 'legacy');
        check($apply(true, new WC_Order([$course], [], true)) === false, 'malformed protected record');
        check($apply(true, new WC_Order([$course], $record)) === false, 'changed persisted line set');
        $historical = new WC_Order([$course, $second]);
        check($apply(true, $historical) === true, 'recordless historical order after SKU opt-in');
        $candidate = new \ReflectionProperty(\Voelgoed\PlatformCore\Commerce\CourseCheckout::class, 'candidate');
        $pending = $record;
        $pending['snapshot']['order'] = 43;
        $pending['previous'] = [];
        $candidate->setValue(null, $pending);
        check($apply(true, $historical) === true, 'unrelated pending order');
        $pending['snapshot']['order'] = 42;
        $candidate->setValue(null, $pending);
        check($apply(true, new WC_Order([$course, $second])) === false, 'pending course-only');
        check($apply(true, new WC_Order([$course])) === false, 'pending line drift');
        unset($pending['course_lines'][12]);
        $candidate->setValue(null, $pending);
        check($apply(true, new WC_Order([$course, $ordinary])) === true, 'pending mixed');
        $candidate->setValue(null, null);
        check($apply(true, new WC_Order([$ordinary])) === true, 'ordinary');
        check($apply(true, null) === true, 'no order');
    }
    echo "course receipt guard tests: PASS\n";
}
