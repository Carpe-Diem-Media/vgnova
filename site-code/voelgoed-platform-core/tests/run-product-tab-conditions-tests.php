<?php
declare(strict_types=1);
define('ABSPATH', __DIR__);
class WC_Product { public function __construct(public int $id) {} }
$GLOBALS['hooks'] = [];
function add_filter($name, $callback, $priority = 10, $args = 1) { $GLOBALS['hooks'][$name] = [$callback, $args]; }
function get_post_type($id) { return $id === 123 ? 'product' : 'post'; }
function get_post($id) { return (object) ['ID' => $id, 'post_type' => get_post_type($id)]; }
function get_the_ID() { return $GLOBALS['post']->ID ?? 0; }
function wc_get_product($id) { return $id === 123 ? new WC_Product($id) : false; }
function apply_filters($name, $value) { if ($name === 'woocommerce_product_tabs') { if (($GLOBALS['product']->id ?? 0) !== 123 || ($GLOBALS['post']->ID ?? 0) !== 123) throw new RuntimeException('Wrong context'); return $GLOBALS['tabs']; } return $value; }
require __DIR__.'/../includes/Product/ProductTabConditions.php';
use Voelgoed\PlatformCore\Product\ProductTabConditions;
function check($test, $msg) { if (! $test) throw new RuntimeException($msg); }
$adapter = new ProductTabConditions(); $adapter->register();
check(($GLOBALS['hooks']['bricks/conditions/result'][1] ?? 0) === 3, 'condition callback arguments');
$GLOBALS['post'] = get_post(123); $prior = new WC_Product(999); $GLOBALS['product'] = $prior;
foreach ([[], ['description'=>[]], ['additional_information'=>[]], ['reviews'=>[]], ['description'=>[], 'additional_information'=>[], 'reviews'=>[]]] as $tabs) {
 $GLOBALS['tabs'] = $tabs;
 foreach (['description','additional_information','reviews','any'] as $value) {
  $expected = $value === 'any' ? count($tabs) > 0 : array_key_exists($value, $tabs);
  foreach (['title','pane'] as $role) check($adapter->filter_result(false, 'vg_woo_product_tab', ['value'=>$value]) === $expected, "$value $role parity");
 }
 check($GLOBALS['product'] === $prior && $GLOBALS['post']->ID === 123, 'globals restored');
}
check($adapter->filter_result(true, 'another_condition', []) === true, 'other conditions unchanged');
check($adapter->filter_result(true, 'vg_woo_product_tab', ['value'=>'unknown']) === false, 'unknown tab rejected');
$GLOBALS['post'] = get_post(1); check($adapter->filter_result(true, 'vg_woo_product_tab', ['value'=>'any']) === false, 'non-product context rejected');
echo "product tab condition tests passed\n";
