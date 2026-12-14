<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Product\ProductReaderFormat;

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../includes/Product/ProductReaderFormat.php';

class WC_Product
{
    public function __construct(private int $id, private int $parent = 0) {}
    public function get_id(): int { return $this->id; }
    public function get_parent_id(): int { return $this->parent; }
}
class WC_Product_Variation extends WC_Product {}
class WP_Post
{
    public function __construct(public int $ID) {}
}
class WC_Cart
{
    public array $items = [];
    public function get_cart(): array { return $this->items; }
}
function WC(): object { return $GLOBALS['woo']; }
function woocommerce_wp_select(array $options): void { $GLOBALS['control'] = $options; }
function check_reader(bool $condition, string $case): void
{
    if (! $condition) {
        throw new RuntimeException($case);
    }
}

vgpc_test_reset();
(new ProductReaderFormat())->register();
do_action('acf/init');
$woo = (object) ['cart' => new WC_Cart()];
$required = static function (WC_Product ...$products) use ($woo): bool {
    $woo->cart->items = array_map(static fn ($p) => ['data' => $p], $products);
    return apply_filters('woocommerce_checkout_registration_required', false);
};
$print = new WC_Product(1);
$book = new WC_Product(2);
$child = new WC_Product_Variation(3, 2);
$sibling = new WC_Product_Variation(4, 2);
check_reader(! $required($print, $child), 'Unclassified basket');
check_reader(apply_filters('woocommerce_checkout_registration_required', true), 'Preserve earlier requirement');
foreach (['ebook', 'audiobook'] as $format) {
    update_field('product_reader_format', $format, 2);
    check_reader($required($print, $book), 'Reader in mixed basket');
    check_reader($required($child), 'Unmarked variation inherits reader parent');
}
$_POST['product_reader_format'] = [4 => 'none', 8 => 'ebook'];
do_action('woocommerce_save_product_variation', 3, 4);
do_action('woocommerce_save_product_variation', 4, 8);
check_reader(! $required($child), 'Print variation overrides digital parent');
check_reader($required($child, $sibling), 'Digital sibling still requires account');
do_action('woocommerce_product_after_variable_attributes', 8, [], new WP_Post(4));
check_reader($control['name'] === 'product_reader_format[8]' && $control['value'] === 'ebook', 'Saved editor selection');
foreach ([[], [8 => 'invalid'], [8 => ['none']]] as $submission) {
    $_POST['product_reader_format'] = $submission;
    do_action('woocommerce_save_product_variation', 4, 8);
    check_reader(get_field('product_reader_format', 4) === 'ebook', 'Absent or invalid input preserves selection');
}
update_field('product_reader_format', 'none', 2);
check_reader($required($sibling), 'Reader variation of print parent');
$_POST['product_reader_format'] = [8 => ''];
do_action('woocommerce_save_product_variation', 4, 8);
check_reader(! $required($sibling), 'Restore inheritance');
echo "Reader product and variation checks passed\n";
