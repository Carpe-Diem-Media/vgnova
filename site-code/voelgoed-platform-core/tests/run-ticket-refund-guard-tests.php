<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Commerce\TicketRefundGuard;

function add_action($name, $callback, $priority, $accepted = 1): void {
    $GLOBALS['hooks'][$name] = $callback;
}
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function get_posts(array $args): array {
    check($args['post_type'] === 'tc_tickets_instances' && $args['post_parent'] === 10
        && $args['post_status'] === ['publish', 'trash'], 'Scope to this order and include cancelled seats');
    return [101, 102, 103, 104, 105];
}
function get_post_meta($id, $key, $single) {
    return match ($key) {
        'item_id' => $id === 105 ? '12' : '11',
        '_tc_is_ticket' => $id === 32 ? 'yes' : '',
    };
}
class Line {
    public function __construct(public int $item, public int|float|string $qty, public int $product = 0) {}
    public function get_quantity() { return $this->qty; }
    public function get_product_id() { return $this->product; }
    public function get_meta($key) { return $key === '_refunded_item_id' ? (string) $this->item : ''; }
}
class WC_Order {
    public function get_items() {
        return [11 => new Line(11, 4, 31), 12 => new Line(12, 1, 31),
            13 => new Line(13, 3, 33), 14 => new Line(14, 2, 32)];
    }
}
function wc_get_order($id) { return $id === 10 ? new WC_Order() : false; }
class WC_Order_Refund {
    public function __construct(public array $lines, public int $id = 0) {}
    public function get_items() { return $this->lines; }
    public function get_parent_id() { return 10; }
    public function get_id() { return $this->id; }
}

$file = dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/TicketRefundGuard.php';
require $file;
check(empty($hooks), 'Disabled on load');
TicketRefundGuard::register();

function exercise(array $lines, bool $reject): void {
    global $hooks;
    $refund = new WC_Order_Refund($lines);
    $original = serialize($refund);
    // Woo catches save exceptions during update_taxes and calculate_totals.
    foreach (['woocommerce_before_order_refund_object_save', 'woocommerce_create_refund'] as $name) {
        $blocked = false;
        try {
            $hooks[$name]($refund, ['refund_id' => 0]);
        } catch (RuntimeException $error) {
            $blocked = str_contains($error->getMessage(), 'kaartjie') && str_contains($error->getMessage(), 'hoeveelheid op 0');
        }
        check($blocked === $reject, "$name unexpected disposition for $original");
        check(serialize($refund) === $original, 'Never rewrite a refund');
    }
}

exercise(['new:line_items0' => new Line(11, -1)], true);
exercise([new Line(13, -2), new Line(11, '1')], true);
exercise([new Line(11, -4)], true);
exercise([new Line(11, '-0.5')], true);
exercise([new Line(14, -1)], true);
exercise([new Line(11, '0'), new Line(13, -1)], false);
exercise([new Line(12, -1)], false);
exercise([], false);
// A veto on an existing Woo refund could delete it in wc_create_refund's catch.
$existing = new WC_Order_Refund([new Line(11, -1)], 91);
$hooks['woocommerce_before_order_refund_object_save']($existing);
$hooks['woocommerce_create_refund']($existing, ['refund_id' => 91]);
echo "Ticket refund guard passed.\n";
