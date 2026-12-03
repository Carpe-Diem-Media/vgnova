<?php
declare(strict_types=1);

// This process loads installed source files, not wp-load.php or any database.
if (PHP_SAPI !== 'cli') {
    exit;
}
if (count($argv) !== 4 || !in_array($argv[3], ['unguarded', 'guarded'], true)) {
    fwrite(STDERR, "Usage: php vgn81-native-verification-source-probe.php <installed WordPress root> <candidate repo root> <unguarded|guarded>\n");
    exit(2);
}
define('ABSPATH', rtrim($argv[1], '/').'/');
define('MINUTE_IN_SECONDS',60);
define('DAY_IN_SECONDS',86400);
define('YEAR_IN_SECONDS',31536000);
define('SECURE_AUTH_COOKIE','secure_auth_fixture');
define('COOKIEPATH','/');
define('COOKIEHASH','fixture');
define('COOKIE_DOMAIN','');
define('WPINC','wp-includes');
require ABSPATH.'wp-includes/plugin.php';

final class WP_User {
    public int $ID=17;
    public string $user_login="fixture";
    public string $user_activation_key="fixture-activation";
    public string $user_pass="fixture-password";
    public string $user_email='fixture@example.invalid';
}
// The native database-backed throttle and transient expiry are covered by the contained HTTP proof.
class WC_Rate_Limiter {
    public static function retried_too_soon($key): bool { return false; }
}
function wp_salt($scheme): string { return "fixture-salt"; }
function is_email($email): bool { return filter_var($email,FILTER_VALIDATE_EMAIL)!==false; }
function check_password_reset_key($key,$login): WP_User|false { return $key==="fixture-key" && $login==="fixture" ? new WP_User() : false; }
function wc_print_notices(): void {}
function wc_lostpassword_url(): string { return '/my-account/lost-password/'; }
function wc_get_template($name, $args): void { $GLOBALS['rendered_confirm_template'] = [$name, $args]; }
function get_transient($key): mixed { return $GLOBALS['transients'][$key] ?? false; }
function set_transient($key,$value,$expiry): void { $GLOBALS['transients'][$key]=$value; }
function delete_transient($key): void { unset($GLOBALS['transients'][$key]); }
function wp_check_password($password,$hash,$id): bool { return $password===$hash; }
class WP_List_Table {}
final class Redirected extends RuntimeException {}
final class Denied extends RuntimeException {}
final class ReportContinued extends RuntimeException {}
function wp_safe_redirect($uri,$status=302,$by='WordPress'): never { throw new Redirected($uri); }
function wp_die($message,$title='',$args=[]): never { throw new Denied($message,$args['response']); }
function absint($value): int { return abs((int)$value); }
function sanitize_text_field($value): string { return trim((string)$value); }
function nocache_headers(): void {}
function add_query_arg($key,$value,$url): string { return $url.'?'.$key.'='.$value; }
function wc_get_page_permalink($page): string { return "/my-account/"; }
function wc_get_account_endpoint_url($endpoint): string { return '/my-account/'.$endpoint.'/'; }
function wc_add_notice($message,$type): void { $GLOBALS['notices'][]=$message; }
function __($value,$domain='default'): string { return apply_filters('gettext_'.$domain,$value,$value,$domain); }
function esc_html__($value,$domain='default'): string { return htmlspecialchars(__($value,$domain),ENT_QUOTES,'UTF-8'); }
function current_user_can($capability): bool { return $capability==='manage_woocommerce'; }
function wp_verify_nonce($nonce,$action): bool { return $nonce==='fixture-'.$action; }
function wp_generate_password($length,$special=false): string { return str_repeat('x',$length); }
function wp_fast_hash($value): string { return hash('sha256',$value); }
function wp_verify_fast_hash($value,$hash): bool { return hash_equals($hash,wp_fast_hash($value)); }
function get_current_blog_id(): int { return 1; }
function get_user_meta($id,$key,$single=false): mixed { return $GLOBALS['fixture_meta'][$id][$key]??''; }
function update_user_meta($id,$key,$value,$previous=''): bool { $GLOBALS['fixture_meta'][$id][$key]=$value; return true; }
function delete_user_meta($id,$key,$value=''): bool { unset($GLOBALS['fixture_meta'][$id][$key]); return true; }
function get_user_by($field,$value): WP_User|false { return $field==='id' && (int)$value===17 ? new WP_User() : false; }
function wc_get_orders($args): array {
    if (($args['customer']??null)!==[[0,'fixture@example.invalid']]) throw new LogicException('Unexpected native selection');
    return array_keys(array_filter($GLOBALS['owners'],static fn($id)=>$id===0));
}
function wc_get_order($id): object {
    return new class($id) {
        private int $owner;
        public function __construct(private int $id) {}
        public function set_customer_id($id): void { $this->owner=$id; }
        public function save(): void { $GLOBALS['fixture_saves']++; $GLOBALS['owners'][$this->id]=$this->owner; }
        public function has_downloadable_item(): bool { return false; }
        public function get_status(): string { return 'processing'; }
    };
}
function _n($single,$plural,$count,$domain='default'): string { return $count===1?$single:$plural; }
function esc_html($text): string { return htmlspecialchars($text,ENT_QUOTES,'UTF-8'); }
function esc_attr($text): string { return esc_html($text); }
function esc_url($text): string { return esc_html($text); }
function wp_nonce_field($action,$name): void {}
function checked($checked): void {}
function esc_html_e($text,$domain='default'): void { echo esc_html__($text,$domain); }
function admin_url($uri=''): string { return '/wp-admin/'.$uri; }
function wp_set_password($password,$id): void { $GLOBALS['reset_id']=$id; }
function is_ssl(): bool { return false; }
function wc_setcookie(...$args): void {}
function wp_password_change_notification($user): void {}
function is_admin(): bool { return true; }
function is_author(): bool { return false; }
function wc_get_container(): object { return $GLOBALS['fixture_container']; }
$GLOBALS['wpdb']=new class { public function get_blog_prefix($id=1): string { return 'wp_'; } };

require $argv[2].'/voelgoed-platform-core/tests/bootstrap.php';
$provider=ABSPATH.'wp-content/plugins/woocommerce';
foreach ([
 'includes/wc-user-functions.php','includes/wc-deprecated-functions.php','src/Enums/OrderInternalStatus.php',
 'src/Internal/Utilities/Users.php','includes/shortcodes/class-wc-shortcode-my-account.php',
 'includes/admin/reports/class-wc-report-customer-list.php',
 'src/Internal/CustomerEmailVerification/CustomerEmailVerification.php',
 'src/Internal/CustomerEmailVerification/EmailVerificationService.php',
 'src/Internal/CustomerEmailVerification/VerificationController.php',
 'src/Internal/CustomerEmailVerification/VerificationEventListener.php',
 'src/Internal/CustomerEmailVerification/Admin/UserProfileField.php',
] as $file) require $provider.'/'.$file;

use Automattic\WooCommerce\Internal\CustomerEmailVerification\CustomerEmailVerification;
use Automattic\WooCommerce\Internal\CustomerEmailVerification\EmailVerificationService;
use Voelgoed\PlatformCore\Plugin;

function expect81(bool $passed,string $case): void {
    if (!$passed) throw new RuntimeException($case);
}
$service=new EmailVerificationService();
$GLOBALS['fixture_container']=new class($service) {
    public function __construct(private EmailVerificationService $service) {}
    public function get($class): object {
        $instance=new $class();
        $instance->init($this->service);
        return $instance;
    }
};
new CustomerEmailVerification();
$protected=$argv[3]==='guarded';
if ($protected) add_action('plugins_loaded',static fn()=>(new Plugin())->register(),20);
do_action('plugins_loaded');
$GLOBALS['fixture_saves']=0;
$GLOBALS['verification_events']=0;
add_action('woocommerce_customer_email_verified',static function(int $id): void {
    if ($id===17) $GLOBALS['verification_events']++;
});
$GLOBALS['owners']=[101=>0,102=>0,103=>23];
$original=$GLOBALS['owners'];
$expected=$protected?$original:[101=>17,102=>17,103=>23];
$user=new WP_User();
$GLOBALS['vgpc_current_user_id']=23;
$key=$service->create_verification_key(17);
$_GET=['wc_verify_email_user'=>'17','wc_verify_email_key'=>$key];
try { do_action('template_redirect'); throw new LogicException('Wrong account not redirected'); }
catch (Redirected $redirect) { expect81(str_contains($redirect->getMessage(),'mismatch'),'Wrong-account refusal'); }
expect81(!$service->is_verified(17) && $service->check_verification_key(17,$key),'Wrong account consumed proof');
$GLOBALS['vgpc_current_user_id']=17;
$_GET['wc_verify_email_key']='invalid';
try { do_action('template_redirect'); throw new LogicException('Invalid key not refused'); }
catch (Redirected $redirect) { expect81(str_contains($redirect->getMessage(),'expired'),'Invalid-key notice'); }
$_GET['wc_verify_email_key']=$key;
$key_meta='_wc_email_verification_key';
$stored_key=Automattic\WooCommerce\Internal\Utilities\Users::get_site_user_meta(17,$key_meta);
$expired_key=preg_replace('/^\d+:/',(string)(time()-2*DAY_IN_SECONDS).':',$stored_key);
Automattic\WooCommerce\Internal\Utilities\Users::update_site_user_meta(17,$key_meta,$expired_key);
try { do_action('template_redirect'); throw new LogicException('Expired key not refused'); }
catch (Redirected $redirect) { expect81(str_contains($redirect->getMessage(),'expired'),'Expired-key notice'); }
expect81($GLOBALS['verification_events']===0 && $GLOBALS['fixture_saves']===0,'Rejected keys caused side effects');
Automattic\WooCommerce\Internal\Utilities\Users::update_site_user_meta(17,$key_meta,$stored_key);
do_action('template_redirect');
expect81(!$service->is_verified(17) && $GLOBALS['owners']===$original,'GET mutated ownership');
$controllers=[];
foreach ($GLOBALS['wp_filter']['template_redirect']->callbacks as $callbacks) {
    foreach ($callbacks as $entry) {
        $callback=$entry['function'];
        if (is_array($callback) && $callback[0] instanceof Automattic\WooCommerce\Internal\CustomerEmailVerification\VerificationController) {
            $controllers[]=$callback[0];
        }
    }
}
expect81(count($controllers)===1 && $controllers[0]->render_confirm_form(),'Native GET confirmation form did not render');
expect81($GLOBALS['rendered_confirm_template']===['myaccount/form-confirm-email.php',[
    'email'=>$user->user_email,'lost_password_url'=>'/my-account/lost-password/',
]],'Unexpected native form template or context');
$_POST=['wc_confirm_email'=>'1','woocommerce-confirm-email-nonce'=>'invalid','wc_confirm_password'=>'fixture-password'];
do_action('template_redirect');
expect81(!$service->is_verified(17) && $GLOBALS['owners']===$original,'Invalid nonce confirmed account');
$_POST['woocommerce-confirm-email-nonce']='fixture-woocommerce-confirm-email';
$_POST['wc_confirm_password']='wrong';
do_action('template_redirect');
expect81(!$service->is_verified(17) && $GLOBALS['owners']===$original,'Wrong password confirmed account');
$_POST['wc_confirm_password']='fixture-password';
for ($i=0;$i<2;$i++) {
    try { do_action('template_redirect'); throw new LogicException('Expected native redirect'); }
    catch (Redirected $redirect) { expect81(str_contains($redirect->getMessage(),$i===0?'confirmed':'my-account'),'Native confirmation/replay redirect'); }
    expect81($service->is_verified(17) && $GLOBALS['owners']===$expected,'Explicit confirmation ownership');
    expect81($GLOBALS['verification_events']===1 && $GLOBALS['fixture_saves']===($protected?0:2),'Confirmation or replay side effects');
    expect81(!$service->check_verification_key(17,$key),'Consumed verification key remained usable');
}
$_POST=[];
echo "Installed explicit confirmation, wrong account and replay passed.\n";

$service->clear_verification(17);
$GLOBALS['owners']=$original;
$GLOBALS['vgpc_current_user_id']=0;
require $provider."/includes/class-wc-form-handler.php";
apply_filters("retrieve_password_notification_email",["to"=>"other@example.invalid"],"fixture-key",$user->user_login,$user);
WC_Shortcode_My_Account::reset_password($user,'fixture-reset-only');
expect81(!$service->is_verified(17) && $GLOBALS['owners']===$original && $GLOBALS['verification_events']===1,'Wrong reset recipient confirmed account');
apply_filters("retrieve_password_notification_email",["to"=>$user->user_email],"fixture-key",$user->user_login,$user);
WC_Shortcode_My_Account::reset_password($user,'fixture-reset-only');
expect81($GLOBALS['reset_id']===17 && $service->is_verified(17) && $GLOBALS['owners']===$expected,'Native password reset ownership');
echo "Installed WooCommerce password reset passed.\n";

$service->clear_verification(17);
$GLOBALS['owners']=$original;
$_POST=['wc_email_verified_nonce'=>'fixture-wc_email_verified_17','wc_email_verified'=>'1'];
do_action('profile_update',17,$user,[]);
expect81($service->is_verified(17) && $GLOBALS['owners']===$expected,'Native profile verification ownership');
echo "Installed administrator profile verification passed.\n";

$report=new class extends WC_Report_Customer_List {
    public function __construct() {}
    public function prepare_items() {}
    public function search_box($text, $id) {}
    public function display() { throw new ReportContinued(); }
};
foreach (['load-woocommerce_page_wc-reports','load-toplevel_page_wc-reports'] as $hook) {
    $GLOBALS['owners']=$original;
    $_GET=['page'=>'wc-reports','tab'=>'customers','report'=>'customer_list','link_orders'=>'17'];
    $_REQUEST=[...$_GET,'_wpnonce'=>'fixture-link_orders'];
    ob_start();
    try {
        do_action($hook);
        $report->output_report();
        throw new LogicException('Unexpected report return');
    } catch (Denied $e) {
        expect81($protected && $e->getCode()===403 && $GLOBALS['owners']===$original,'Report denial');
    } catch (ReportContinued) {
        expect81(!$protected && $GLOBALS['owners']===$expected,'Installed direct report assignment');
    } finally { ob_end_clean(); }
}
// The deprecated wrapper remains a callable PHP API. The application boundary
// deliberately contains installed entry points, not arbitrary plugin PHP.
$_GET = [];
do_action('load-woocommerce_page_wc-reports');
expect81(($GLOBALS['owners'][103] ?? null)===23,'Existing assigned order changed');
echo "Installed legacy report and both WordPress load hooks passed.\n";

foreach ([
    'Confirm your email address to check for past orders and link them to your account.'=>'Confirm the email address for your account.',
    'Confirming the email address also links any past guest orders placed with it to this account.'=>'This confirms the current email address for this account.',
    "Once you've confirmed that %s is your email address, we'll link any past orders to your account."=>'Use the link below to confirm %s as your account email address.',
    'Confirm your email address to check for past orders. A confirmation link was sent recently — please check your inbox.'=>'A confirmation link was sent recently. Please check your inbox.',
] as $original_message=>$replacement) {
    expect81(__($original_message,'woocommerce')===($protected?$replacement:$original_message),'Verification message mismatch');
}
echo "Verification message replacements passed. Native throttle and transient expiry are outside offline coverage.\n";
