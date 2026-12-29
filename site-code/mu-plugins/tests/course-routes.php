<?php
// Exercise the adapter without loading WordPress or creating a cart.
define('ABSPATH', __DIR__);
define('OBJECT', 'OBJECT');
function get_page_by_path($slug, $output, $types) { return $slug === 'lesson' ? (object)['ID'=>101] : null; }
function add_action(...$args) {}
function add_filter($hook, $callback, $priority = 10, $accepted = 1) {
    if ($hook === 'masteriyo_get_template') $GLOBALS['button_filter'] = [$callback, $accepted];
}
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function absint($value) { return abs((int) $value); }
function taxonomy_exists($name) { return false; }
function get_posts($args) { return $args['post_type'] === 'product' ? [101] : []; }
function is_singular($type) { return $type === 'product'; }
function get_queried_object_id() { return $GLOBALS['id']; }
function get_post_type($id) { return $id === 201 ? 'mto-course' : 'product'; }
function get_post_meta($id, $key, $single) {
    if ($key === '_wc_product_id' && $id === 201) return $GLOBALS['mapping'];
    return $id === 101 ? 201 : '';
}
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

// The native template handles access, completion, registration and pending payment.
function wc_get_product($id) { return $id === 101 ? $GLOBALS['linked'] : false; }
function masteriyo_can_start_course($course) { return $course->canStart; }
function masteriyo_is_user_enrolled_in_course($id) { return $GLOBALS['course']->enrolled; }
function masteriyo_course_order_awaiting_payment($id) { return $GLOBALS['course']->pending; }

$course = new class {
    public $mode = 'one_time', $price = '99.00', $priceType = 'paid', $purchasable = true;
    public $canStart = false, $enrolled = false, $pending = false;
    function get_id() { return 201; }
    function get_access_mode() { return $this->mode; }
    function get_price_type() { return $this->priceType; }
    function get_price() { return $this->price; }
    function is_purchasable() { return $this->purchasable; }
};
$linked = new class {
    public $type = 'mto_course', $stock = false, $courseId = '201', $status = 'publish';
    function is_type($types) { return in_array($this->type, $types, true); }
    function get_status() { return $this->status; }
    function get_meta($key) { return $key === '_masteriyo_course_id' ? $this->courseId : ''; }
    function is_in_stock() { return $this->stock; }
};
$mapping = '101';
[$button, $accepted] = $button_filter;
check_route($accepted === 3, 'Template arguments missing');
$select = static fn($progress = false) => $button('native', 'enroll-button.php', ['course'=>$course, 'progress'=>$progress]);
ob_start();
include $select();
$notice = trim(ob_get_clean());
check_route($notice === '<p lang="af">Hierdie kursus is tans nie te koop nie.</p>', 'Expected plain availability text');
check_route($button('native', 'course-price.php', ['course'=>$course]) === 'native', 'Changed another template');
$course->enrolled = true;
check_route($select() !== 'native', 'Inactive enrolment exposed unavailable purchase');
$course->canStart = true;
check_route($select() === 'native', 'Active learner lost course action');
$course->canStart = $course->enrolled = false;
foreach (['canStart'=>true, 'pending'=>true, 'purchasable'=>false, 'price'=>'0.00', 'priceType'=>'free'] as $field=>$value) {
    $saved = $course->$field;
    $course->$field = $value;
    check_route($select() === 'native', "Changed course state $field");
    $course->$field = $saved;
}
check_route($select(new class { function get_status() { return 'completed'; } }) === 'native', 'Changed completion');
foreach (['open', 'need_registration', 'close'] as $mode) {
    $course->mode = $mode;
    check_route($select() === 'native', "Changed access mode $mode");
}
$course->mode = 'recurring';
$linked->type = 'mto_course_recurring';
check_route($select() !== 'native', 'Missing unavailable recurring status');
foreach (['stock'=>true, 'type'=>'simple', 'courseId'=>'202', 'status'=>'draft'] as $field=>$value) {
    $saved = $linked->$field;
    $linked->$field = $value;
    check_route($select() === 'native', "Changed product state $field");
    $linked->$field = $saved;
}
foreach ([0, 999] as $mapping) {
    check_route($select() === 'native', 'Changed absent or unresolved link');
}
echo "Course purchase presentation passed\n";
