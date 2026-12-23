<?php
// Exercise the adapter without loading WordPress or creating a cart.
define('ABSPATH', __DIR__);
define('OBJECT', 'OBJECT');
function get_page_by_path($slug, $output, $types) { return $slug === 'lesson' ? (object)['ID'=>101] : null; }
function add_action(...$args) {}
function add_filter(...$args) {}
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function absint($value) { return abs((int) $value); }
function taxonomy_exists($name) { return false; }
function get_posts($args) { return $args['post_type'] === 'product' ? [101] : []; }
function is_singular($type) { return $type === 'product'; }
function get_queried_object_id() { return $GLOBALS['id']; }
function get_post_type($id) { return $id === 201 ? 'mto-course' : 'product'; }
function get_post_meta($id, $key, $single) { return $id === 101 ? 201 : ''; }
function get_post_status($id) { return $GLOBALS['status']; }
function get_permalink($id) { return "/course/$id/"; }
function wc_get_cart_url() { return '/cart/'; }
function wp_safe_redirect($url, $status) { throw new RuntimeException($url, $status); }

class WP_Query {
    public array $vars = ['post_type'=>'product', 'post__not_in'=>[99], 'name'=>'lesson'];
    function __construct(private bool $single) {}
    function is_main_query() { return true; }
    // At pre_get_posts there is no post object for a typed singular check.
    function is_singular($type = '') { return $this->single && $type === ''; }
    function is_post_type_archive($type) { return !$this->single; }
    function is_tax($types) { return false; }
    function get($key) { return $this->vars[$key] ?? null; }
    function set($key, $value) { $this->vars[$key] = $value; }
}

require dirname(__DIR__) . '/vg-masteriyo-course-products.php';
function check_route($ok, $message) {
    if (!$ok) throw new LogicException($message);
}
$status = 'publish';
$single = new WP_Query(true);
vg_masteriyo_course_product_hide_from_main_queries($single);
check_route($single->get('post__not_in') === [99], 'Product single was filtered out');
$archive = new WP_Query(false);
vg_masteriyo_course_product_hide_from_main_queries($archive);
check_route($archive->get('post__not_in') === [99,101], 'Catalogue lost its exclusions');

$id = 101;
$status = 'publish';
foreach ([['',301,'/course/201/'], ['101',303,'/cart/']] as [$add, $code, $url]) {
    $_REQUEST = $add === '' ? [] : ['add-to-cart'=>$add];
    try {
        vg_masteriyo_course_product_redirect_single();
        throw new LogicException('Missing redirect');
    } catch (RuntimeException $redirect) {
        check_route([$redirect->getCode(), $redirect->getMessage()] === [$code, $url], 'Wrong redirect');
    }
}
$status = 'draft';
$draft = new WP_Query(true);
vg_masteriyo_course_product_hide_from_main_queries($draft);
check_route($draft->get('post__not_in') === [99,101], 'Draft course product became public');
vg_masteriyo_course_product_redirect_single();
$status = 'publish';
$id = 102;
vg_masteriyo_course_product_redirect_single();
echo "Course product routes passed\n";
