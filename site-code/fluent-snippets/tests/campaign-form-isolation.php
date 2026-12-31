<?php
declare(strict_types=1);

// Portable callback tests. No WordPress bootstrap or cart writes.
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function add_filter($name, $fn, $priority = 10, $count = 1) {
    $GLOBALS['hooks'][$name][$priority][spl_object_id($fn)] = $fn;
    ksort($GLOBALS['hooks'][$name]);
}
function add_action(...$args) { add_filter(...$args); }
function remove_filter($name, $fn, $priority = 10) {
    unset($GLOBALS['hooks'][$name][$priority][spl_object_id($fn)]);
}
function remove_action(...$args) { remove_filter(...$args); }
function apply_filters($name, $value, ...$args) {
    foreach ($GLOBALS['hooks'][$name] ?? [] as $callbacks) {
        foreach ($callbacks as $fn) $value = $fn($value, ...$args);
    }
    return $value;
}
$scripts = [];
function wp_add_inline_script($handle, $code, $position) {
    $GLOBALS['scripts'][] = [$handle, $code, $position];
    return true;
}
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function is_feed() { return false; }
function is_preview() { return false; }
function is_singular($type) { return $type === 'page'; }
function doing_filter($name) { return $name === 'the_content'; }
function get_queried_object_id() { return $GLOBALS['page']; }
function get_post_field($key, $id, $context) { return 'fixture'; }
function parse_blocks($content) { return $GLOBALS['blocks']; }
function esc_attr($s) { return htmlspecialchars($s); }
function wc_get_product($id) { return $GLOBALS['products'][$id] ?? false; }
class WP_Block_Supports { public static $block_to_render; }
class WC_Product {
    function __construct(public int $id, public string $type, public int $min) {}
    function get_id() { return $this->id; }
    function get_type() { return $this->type; }
    function get_min_purchase_quantity() { return $this->min; }
    function is_virtual() { return false; }
    function is_downloadable() { return false; }
}
function panel(int $id, string $slot): array {
    return ['blockName'=>'woocommerce/single-product', 'attrs'=>['productId'=>$id,'className'=>'c-purchase-panel'],
        'innerBlocks'=>[['blockName'=>'woocommerce/add-to-cart-form', 'attrs'=>['className'=>"c-purchase-panel__form c-purchase-panel__form--$slot"], 'innerBlocks'=>[]]]];
}
$page = 71;
$products = [101=>new WC_Product(101,'simple',2),202=>new WC_Product(202,'variable',1),303=>new WC_Product(303,'variable',1)];
$pair = $blocks = [panel(101,'a'), panel(202,'b')];
$source = dirname(__DIR__) . '/vgn86-campaign-form-isolation.php';
if (is_file($source)) {
    $bound = str_replace('[] /* campaign page IDs */', '[71, 72]', file_get_contents($source), $count);
    check($count === 1, 'page binding');
    eval(substr($bound, 6));
}
add_filter('woocommerce_quantity_input_args', static function ($args, $product) {
    if ($product->id === 202 && $args['input_value'] === 1) $args['input_value'] = 3;
    return $args;
}, 10, 2);
function quantity($product) {
    $args = ['input_name'=>'quantity','min_value'=>$product->min,'max_value'=>12,'step'=>1,'readonly'=>false,
        'input_value'=>isset($_POST['quantity']) ? (int)$_POST['quantity'] : $product->min];
    $result = apply_filters('woocommerce_quantity_input_args', $args, $product);
    check(array_diff_assoc($result, $args) === [] || array_keys(array_diff_assoc($result, $args)) === ['input_value'], 'changed constraints');
    return $result['input_value'];
}
$native = static function ($attrs, $content, $block) {
    global $product;
    $product = wc_get_product($block->context['postId']);
    if ($content === 'throw') throw new LogicException('fixture');
    if ($content === 'empty') return '';
    $current = WP_Block_Supports::$block_to_render;
    WP_Block_Supports::$block_to_render = ['blockName'=>'other','attrs'=>[]];
    check(quantity($product) === (int)($_POST['quantity'] ?? ($product->id === 202 ? 3 : 2)), 'nested quantity');
    WP_Block_Supports::$block_to_render = $current;
    ob_start();
    apply_filters('woocommerce_before_add_to_cart_button', null);
    return ob_get_clean() . 'qty=' . quantity($product);
};
$register = ['render_callback'=>$native];
check(apply_filters('register_block_type_args',$register,'core/group') === $register, 'other block');
$callback = apply_filters('register_block_type_args',$register,'woocommerce/add-to-cart-form')['render_callback'];
function renderForm($entry, $content = '') {
    global $callback;
    $form = $entry['innerBlocks'][0];
    WP_Block_Supports::$block_to_render = $form;
    return $callback($form['attrs'], $content, (object)['context'=>['postId'=>$entry['attrs']['productId']], 'parsed_block'=>$form]);
}
$page = 73;
renderForm($pair[0]);
$page = 71;
check(!$scripts, 'unrelated page changed Bricks');
$_SERVER['REQUEST_METHOD']='POST';
$blocks = [['blockName'=>'core/columns', 'attrs'=>[], 'innerBlocks'=>[
    ['blockName'=>'core/column', 'attrs'=>[], 'innerBlocks'=>[$pair[0]]],
    ['blockName'=>'core/column', 'attrs'=>[], 'innerBlocks'=>[$pair[1]]],
]]];
$_POST=['vgn86_panel'=>'71:a:101','add-to-cart'=>'101','quantity'=>'4'];
check(str_ends_with(renderForm($pair[1]), 'qty=3'), 'columns discarded sibling quantity isolation');
$blocks=$pair;
foreach ([[101,'a',4,4,3],[101,'a',5,5,3],[202,'b',6,2,6],[202,'b',7,2,7]] as [$parent,$slot,$qty,$left,$right]) {
    $_POST=['vgn86_panel'=>"71:$slot:$parent",'add-to-cart'=>(string)$parent,'quantity'=>(string)$qty];
    if ($slot==='b') $_POST += ['product_id'=>'202','variation_id'=>'204','attribute_kleur'=>'red'];
    $original = $_POST;
    foreach ([$left,$right] as $key=>$expected) {
        $html=renderForm($pair[$key]);
        check(str_ends_with($html,"qty=$expected"), "POST $qty leaked into slot $key: $html");
        check(str_contains($html, 'data-vgn86-native') && substr_count($html,'name="vgn86_panel"')===1 && str_contains($html,$key?'71:b:202':'71:a:101'), 'form identity');
    }
    check($original===$_POST,'POST changed');
}
check(count($scripts) === 1 && $scripts[0][0] === 'bricks-woocommerce'
    && $scripts[0][2] === 'after', 'expected one campaign adjustment after Bricks');
$valid=$_POST;
foreach ([['vgn86_panel'=>null],['vgn86_panel'=>'72:b:202'],['vgn86_panel'=>'71:a:202'],['product_id'=>'101'],['add-to-cart'=>'101'],['vgn86_panel'=>[]]] as $bad) {
    $_POST=$bad+$valid;
    check(str_ends_with(renderForm($pair[0]),'qty=7'),'invalid marker changed input');
}
$_POST=$valid;
$unmarked=$pair[0];
$unmarked['innerBlocks'][0]['attrs']=[];
check(renderForm($unmarked)==='qty=7','unrelated same parent');
$page=72;
check(str_ends_with(renderForm($pair[0]),'qty=7'),'cross-page');
$page=73;
check(renderForm($pair[0])==='qty=7','other page');
$page=71;
foreach ([[$pair[0],panel(101,'b')],[$pair[0],panel(202,'a')], [panel(303,'a'),$pair[1]]] as $blocks) {
    check(renderForm($blocks[0])==='qty=7','excluded pair');
}
$blocks=$pair;
try {renderForm($pair[0],'throw'); throw new RuntimeException('swallowed exception');}
catch (LogicException $e) { check($e->getMessage()==='fixture','wrong exception'); }
check(renderForm($pair[0],'empty')==='', 'native empty');
check(quantity($product)===7 && empty($hooks['woocommerce_before_add_to_cart_button'][10])
    && empty($hooks['woocommerce_quantity_input_args'][PHP_INT_MIN]), 'leaked hooks');

// The second campaign reuses the variable product in slot A beside a different simple product.
$page = 72;
$products[404] = new WC_Product(404, 'simple', 5);
$blocks = [panel(202, 'a'), panel(404, 'b')];
$_POST = ['vgn86_panel'=>'72:a:202', 'add-to-cart'=>'202', 'product_id'=>'202',
    'variation_id'=>'204', 'attribute_kleur'=>'red', 'quantity'=>'7'];
check(str_ends_with(renderForm($blocks[0]), 'qty=7'), 'variable retry lost its quantity in slot A');
check(str_ends_with(renderForm($blocks[1]), 'qty=5'), 'slot B lost its own minimum');
$_POST = ['vgn86_panel'=>'72:b:404', 'add-to-cart'=>'404', 'quantity'=>'8'];
check(str_ends_with(renderForm($blocks[0]), 'qty=3'), 'slot A lost the variable extension default');
check(str_ends_with(renderForm($blocks[1]), 'qty=8'), 'simple retry lost its quantity in slot B');
echo "Campaign form isolation passed\n";
