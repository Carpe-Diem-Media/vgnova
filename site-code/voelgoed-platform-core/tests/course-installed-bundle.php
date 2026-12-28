<?php
// Optional offline check. Pass Masteriyo's plugin directory and WordPress wp-includes.
define('ABSPATH','/nonexistent/');
foreach(['includes/Abstracts/ObjectQuery','includes/Query/UserCourseQuery','includes/Enums/PostStatus','includes/Enums/OrderStatus','includes/Enums/UserCourseStatus','addons/wc-integration/Enums/WcCourseProductType','addons/wc-integration/WcIntegrationAddon'] as $f) require $argv[1].'/'.$f.'.php';
require dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/PaystackAttempt.php';
require dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/CourseEnrollmentGuard.php';
function wp_parse_args($a,$d){return $a+$d;}
function get_option($n){return 10;}
function absint($v){return abs((int)$v);}
require $argv[2].'/plugin.php';
function delete_user_meta(...$a){$GLOBALS['deletes']++;}
function wc_get_logger(){return new class{function error($msg,$args){$GLOBALS['review'][]=$args['order_id'];}};}
class WC_Order_Item_Product {
 function get_id(){return 44;} function get_product_id(){return 42;} function get_variation_id(){return 0;}
}
class WC_Order {
 function get_id(){return 99;} function get_customer_id(){return 78;} function get_meta(...$a){return [];}
 function get_items(){return [new WC_Order_Item_Product];}
}
function wc_get_product($id){return new class{
 function get_type(){return 'mto_course_bundle';} function get_id(){return 42;}
 function get_meta($k,...$a){return $k==='_masteriyo_course_bundle_id'?80:[];}
};}
function masteriyo_get_bundle_product($id){return new class{function get_courses(){return [56];}};}
function masteriyo_get_course($id){return new class{function get_id(){return 56;}};}
function masteriyo($name){return new class{
 function query($args){return [$this];} function get_user_id(){return 78;} function get_course_id(){return 56;}
 function set_status($s){$GLOBALS['status']=$s;} function save(){$GLOBALS['writes']++;}
};}
$wpdb=new class {
 public $last_error='', $prefix='wp_', $postmeta='wp_postmeta', $marked=true;
 function prepare($q,...$a){return [$q,$a];} function get_col($s){return [];}
 function get_var($s){[$q,$a]=$s;if(str_contains($q,'LOCATE')){if($a!==[78,56]) throw new Exception('pair');return $this->marked?907:null;}return 1;}
};
$vendor=Masteriyo\Addons\WcIntegration\WcIntegrationAddon::instance();
$vendor->setting=new class{function get($key){return ['refunded'];}};
foreach(['woocommerce_new_order','woocommerce_update_order'] as $hook)add_action($hook,[$vendor,'create_user_course']);
add_action('woocommerce_order_status_changed',[$vendor,'change_order_status']);
Voelgoed\PlatformCore\Commerce\CourseEnrollmentGuard::install($vendor);
add_action('woocommerce_order_status_changed', static function () {
    if(current_action() !== 'woocommerce_order_status_changed') throw new Exception('nested action leaked');
}, 20);
$writes=$deletes=0;$review=[];$status='active';
do_action('woocommerce_order_status_changed',99,'completed','refunded',new WC_Order);
if(doing_action('woocommerce_order_status_changed') || current_action()) throw new Exception('leaked action');
if($writes||$deletes||$review!==[99]||$status!=='active') throw new Exception('managed');
echo "PASS installed native bundle refund blocked before metadata change or save for marked pair\n";
$wpdb->marked=false;
do_action('woocommerce_order_status_changed',99,'completed','refunded',new WC_Order);
if(doing_action('woocommerce_order_status_changed') || current_action()) throw new Exception('leaked action');
if($writes!==1||$deletes!==1||$status!=='inactive') throw new Exception('ordinary');
echo "PASS installed native bundle refund deactivated unmarked pair\n";
