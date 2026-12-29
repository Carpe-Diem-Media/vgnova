<?php
namespace Voelgoed\PlatformCore\Taxonomy {
    class ContentTopicRoles {
        function get_primary_topic($id) { return $GLOBALS['topic']; }
        function get_direct_topics($id) { return [$GLOBALS['topic']]; }
    }
}
namespace {
define('ABSPATH', __DIR__);
require dirname(__DIR__, 2) . '/voelgoed-platform-core/includes/Event/EventParticipationBricks.php';
class WP_Post {
    function __construct(public int $ID, public string $post_type, public string $post_status = 'publish', public string $post_password = '') {}
}
class WP_Term {
    public $term_id = 1, $parent = 0, $taxonomy = 'content_topic', $slug = 'self';
}
class WC_Product {
    public $meta = [], $children = [], $stock = 1, $active = true, $download = false, $visible = true, $backorder = false;
    function __construct(public int $id, public string $type = 'simple') {}
    function get_id() { return $this->id; }
    function get_meta($key) { return $this->meta[$key] ?? ''; }
    function is_type($types) { return in_array($this->type, (array) $types, true); }
    function get_catalog_visibility() { return $this->visible ? 'visible' : 'hidden'; }
    function is_visible() { return $this->visible; }
    function is_viewable() { return true; }
    function is_purchasable() { return true; }
    function is_in_stock() { return $this->stock > 0 || $this->backorder; }
    function managing_stock() { return true; }
    function backorders_allowed() { return $this->backorder; }
    function get_stock_quantity() { return $this->stock; }
    function is_downloadable() { return $this->download; }
    function variation_is_active() { return $this->active; }
    function get_available_variations($format) { return $format === 'objects' ? $this->children : []; }
    function get_cross_sell_ids() { return [11, 10, 14, 12]; }
    function get_upsell_ids() { return $this->get_cross_sell_ids(); }
}
function add_action($hook, $fn, ...$args) { add_filter($hook, $fn); }
function add_filter($hook, $fn, ...$args) { $GLOBALS['hooks'][$hook][] = $fn; }
function run_hook($hook, $value = null, ...$args) {
    foreach ($GLOBALS['hooks'][$hook] ?? [] as $fn) $value = $fn($value, ...$args);
    return $value;
}
function get_field($name, $store) {
    $value = $GLOBALS['selected'];
    return run_hook('acf/pre_format_value', null, $value, $store, ['name' => $name]) ?? $value;
}
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_type($id) { return get_post($id)?->post_type; }
function get_post_status($id) { return get_post($id)?->post_status; }
function get_post_meta($id, $key, $single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function get_the_terms($id, $taxonomy) { return false; }
function get_queried_object_id() { return $GLOBALS['article']; }
function get_queried_object() { return $GLOBALS['topic']; }
function wp_get_post_terms($id, $tax, $args) { return $GLOBALS['contexts']; }
function is_wp_error($v) { return false; }
function absint($id) { return abs((int) $id); }
function is_singular($type) { return $GLOBALS['page'] === $type; }
function is_tax($tax) { return $GLOBALS['page'] === 'topic'; }
function is_cart() { return $GLOBALS['page'] === 'cart'; }
function is_admin() { return false; }
function wp_is_serving_rest_request() { return $GLOBALS['rest']; }
function is_preview() { return false; }
function is_feed() { return false; }
function wp_doing_ajax() { return false; }
function get_current_user_id() { return $GLOBALS['viewer']; }
function is_user_logged_in() { return get_current_user_id() > 0; }
function nocache_headers() { $GLOBALS['private'] = true; }
function pmpro_has_membership_access($id) { return $GLOBALS['denied'] !== $id; }
function pmpro_hasMembershipLevel($level) { return in_array($level, $GLOBALS['levels'], true); }
function wc_get_product($id) { return $GLOBALS['products'][$id] ?? false; }
function wc_get_loop_prop($key) { return $GLOBALS['loop']; }
function wc_get_held_stock_quantity($product) { return $GLOBALS['holds'][$product->id] ?? 0; }
function wc_get_customer_available_downloads($user) { return $GLOBALS['rights'][$user] ?? []; }
function masteriyo_get_user_course_by_user_and_course($user, $course) {
    if ($course !== 30 || $user !== $GLOBALS['enrolled']) return false;
    return new class {
        function get_status() { return $GLOBALS['status']; }
        function get_meta($key) { return $key === '_wc_order_id' ? 90 : ''; }
    };
}
function masteriyo_can_start_course($course, $user) { return $GLOBALS['can_start']; }
function wc_get_order($id) {
    return $id === 90 ? new class {
        function get_customer_id() { return $GLOBALS['customer']; }
        function has_status($status) { return $status === $GLOBALS['order_status']; }
        function get_items() { return [new class {
            function get_product_id() { return $GLOBALS['line_product']; }
        }]; }
    } : false;
}
function masteriyo_get_course($id) { return $GLOBALS['course']; }
function masteriyo_course_order_awaiting_payment($id, $user) { return $GLOBALS['pending']; }
function check($ok, $name) {
    if (!$ok) throw new RuntimeException($name);
    $GLOBALS['passed'][] = $name;
}
require dirname(__DIR__) . '/2-vg-article-dynamic-tags.php';
require dirname(__DIR__) . '/vg-featured-eligibility.php';
$base = $hooks;
$topic = new WP_Term();
$page = 'post';
$article = 1;
$viewer = 7;
$rest = $pending = $private = false;
$denied = $enrolled = 0;
$contexts = ['editorial'];
$levels = [8];
$pmprowoo_product_levels = [11 => 8];
$rights = [7 => [['product_id' => 12]]];
foreach ([10,11,12,13,14,15] as $id) {
    $posts[$id] = new WP_Post($id, 'product');
    $products[$id] = new WC_Product($id);
}
$products[11]->meta['_membership_product_level'] = '8';
$products[12]->download = true;
$products[13]->type = 'variable';
$products[13]->children = [$first = new WC_Product(21), $second = new WC_Product(22)];
$holds = [21 => 1];
$second->active = false;
$posts[30] = new WP_Post(30, 'mto-course');
$course = new WC_Product(30);
$meta[30]['_wc_product_id'] = 15;
$products[15]->type = 'mto_course';
$products[15]->visible = false;
$products[15]->meta['_masteriyo_course_id'] = 30;
$posts[40] = new WP_Post(40, 'tc_events');
$meta[40] = ['event_date_time' => '2020-01-01 12:00', 'event_end_date_time' => '2099-01-01 12:00'];
$selected = 11;
run_hook('template_redirect');
check($private && DONOTCACHEPAGE, 'private before render');
check(vg_article_get_featured_content_post_id() === 0, 'same level');
$levels = [9];
foreach ([1, 2] as $article) check(vg_article_get_featured_content_post_id() === 11, 'other programme');
$contexts = ['leefstyl'];
check(vg_article_get_featured_content_post_id() === 0, 'commercial article');
$page = 'topic';
check(vg_article_get_featured_content_post_id() === 11, 'topic');
$selected = 12;
check(vg_article_get_featured_content_post_id() === 0 && get_field('featured_self', 'other') === 12, 'download, other option');
$viewer = 0;
check(vg_article_get_featured_content_post_id() === 12, 'guest');
$viewer = 7;
$selected = 30;
check(vg_article_get_featured_content_post_id() === 30, 'canonical course');
$status = 'active';
$can_start = true;
$order_status = 'completed';
$customer = $enrolled = 7;
$line_product = 15;
check(vg_article_get_featured_content_post_id() === 0, 'already enrolled');
$can_start = false;
check(vg_article_get_featured_content_post_id() === 30, 'expired before revocation job');
$status = 'inactive';
$order_status = 'on-hold';
check(vg_article_get_featured_content_post_id() === 0, 'linked Woo payment on hold');
$customer = 8;
check(vg_article_get_featured_content_post_id() === 30, 'foreign order');
$customer = 7;
$line_product = 14;
check(vg_article_get_featured_content_post_id() === 30, 'different order line');
$line_product = 15;
$order_status = 'cancelled';
check(vg_article_get_featured_content_post_id() === 30, 'abandoned order');
$enrolled = 8;
$holds[15] = 1;
check(vg_article_get_featured_content_post_id() === 0, 'held backing product');
$holds[15] = 0;
$pending = true;
check(vg_article_get_featured_content_post_id() === 0, 'pending course order');
$pending = false;
$selected = 40;
check(vg_article_get_featured_content_post_id() === 40, 'event');
$meta[40]['event_end_date_time'] = '2021-01-01 12:00';
check(vg_article_get_featured_content_post_id() === 0, 'ended event');
$products[10]->meta = ['_tc_is_ticket' => 'yes', '_event_name' => '40'];
check(!vg_pitch_product(10), 'ended Bridge ticket');
$products[10]->meta = [];
$selected = 13;
check(vg_article_get_featured_content_post_id() === 0, 'held or disabled children');
$first->backorder = true;
check(vg_article_get_featured_content_post_id() === 13, 'native backorders allowed');
$first->backorder = false;
$second->active = true;
check(vg_article_get_featured_content_post_id() === 13, 'available sibling');
$denied = 13;
check(vg_article_get_featured_content_post_id() === 0, 'PMPro restriction');
$levels = [8];
$hooks = $base;
$page = 'product';
run_hook('template_redirect');
$ids = [11,10,14,12];
$loop = 'related';
check(run_hook('woocommerce_product_get_upsell_ids', $ids) === $ids, 'related exclusions untouched');
$loop = 'up-sells';
check(run_hook('woocommerce_product_get_upsell_ids', $ids) === [10,14], 'classic upsell');
check(run_hook('woocommerce_cart_crosssell_ids', $ids) === [10,14], 'classic cart');
if (class_exists(Automattic\WooCommerce\Blocks\BlockTypes\ProductCollection\HandlerRegistry::class)) {
    $handlers = (new Automattic\WooCommerce\Blocks\BlockTypes\ProductCollection\HandlerRegistry())->register_core_collections();
}
foreach (['upsells' => 'upsellsProductReferences', 'cross-sells' => 'crossSellsProductReferences'] as $name => $key) {
    $collection = 'woocommerce/product-collection/' . $name;
    $block = (object) ['context' => ['query' => ['isProductCollectionBlock' => true], 'collection' => $collection]];
    $query = isset($handlers) ? $handlers[$collection]['build_query']([$key => [13]]) : ['post__in' => $ids];
    check(run_hook('query_loop_block_query_vars', $query, $block)['post__in'] === [10,14], $name);
    check(run_hook('query_loop_block_query_vars', ['post__in' => [11,12]], $block)['post__in'] === [0], 'no autofill');
}
$block->context['collection'] = 'woocommerce/product-collection/hand-picked';
check(run_hook('query_loop_block_query_vars', ['post__in' => $ids], $block)['post__in'] === $ids, 'hand-picked block');
$hooks = $base;
$rest = true;
$wp = (object) ['query_vars' => ['rest_route' => '/wc/store/v1/cart']];
check(run_hook('woocommerce_cart_crosssell_ids', $ids) === [10,14], 'cart API');
$wp->query_vars['rest_route'] = '/wc/store/v1/batch';
check(run_hook('woocommerce_cart_crosssell_ids', $ids) === [10,14], 'cart response inside Store API batch');
$wp->query_vars['rest_route'] = '/wc/store/v1/products';
check(run_hook('woocommerce_cart_crosssell_ids', $ids) === $ids, 'public API unchanged');
echo count($passed) . " featured eligibility checks passed\n";
}
