<?php
declare(strict_types=1);
$base = dirname(__DIR__) . '/includes/';
foreach (['Contracts/DashboardAction.php','Contracts/DashboardCard.php','Config/AfrikaansLabels.php','Dashboard/DashboardContext.php','Dashboard/DashboardRegistry.php'] as $file) require $base . $file;
require dirname(__DIR__) . '/includes/Bricks/DashboardQueryProvider.php';
use Voelgoed\PlatformCore\Bricks\DashboardQueryProvider;
define('OBJECT', 'OBJECT');
if (! getenv('TEST_NO_PRIVATE')) define('DONOTCACHEPAGE', true);
function home_url() { return $GLOBALS['host']; }
function is_admin() { return false; }
function get_current_user_id() { return $GLOBALS['uid']; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function get_queried_object_id() { return $GLOBALS['page']; }
function get_page_by_path($path, $output, $type) { return $GLOBALS['pages'][$path] ?? null; }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES); }
function wp_date($format) { return '2026-12-27'; }
function check($condition, $message) { if (!$condition) throw new Exception($message); }
$host = 'https://other.example'; $uid = 7; $page = 501;
$pages = ['my-voelgoed'=>(object)['ID'=>500], 'my-voelgoed/membership'=>(object)['ID'=>501,'post_parent'=>500], 'my-voelgoed/subscriptions'=>(object)['ID'=>502,'post_parent'=>500]];
$level = ['level_name'=>'A & B', 'status_label'=>'Aktief', 'start_date'=>'2026-01-01','expiry_date'=>''];
$sub = ['product_name'=>'Plan', 'subscription_id'=>'42', 'status'=>'active', 'status_label'=>'Aktief', 'next_payment_date'=>'2027-01-01', 'actions'=>['manage'=>['url'=>'https://other.example/my-account/view-subscription/42/']]];
$registry = new class($level, $sub) {
    public function __construct(private array $level, private array $sub) {}
    public function card($view, $context) {
        $id = $context->user_id();
        if ($id === 9) throw new Exception('provider unavailable');
        return ['visible'=>true,'availability'=>'available','items'=>$id === 7 ? [$view === 'membership' ? $this->level : $this->sub] : [],'label'=>'Plan','summary'=>'','actions'=>[],'content_state'=>'populated'];
    }
};
$provider = new DashboardQueryProvider($registry);
// Bricks removes objectType before the preparation hook.
$query = ['query'=>['arrayEditor'=>'[]']];
$_SERVER['REQUEST_URI'] = '/my-voelgoed/membership/';
$rows = fn($id) => $provider->prepare_plan_rows($query, $id)['query']['arrayItems'];
if (getenv('TEST_NO_PRIVATE')) {
    check($rows('vmbrow') === [], 'private cache guard');
    echo "PASS private cache guard\n";
    exit;
}
check(($rows('vmbrow')[0]['title'] ?? '') === 'A &amp; B', 'membership projection');
check($provider->render_plan_element(true, (object)['id'=>'vgs105']) === false, 'missing PMPro action');
$uid = 8; check($rows('vmbrow') === [], 'second viewer isolation');
$uid = 0; check($rows('vmbrow') === [], 'guest isolation');
$uid = 9; check($rows('vmbrow') === [], 'unavailable provider');
$uid = 7; $page = 502; $_SERVER['REQUEST_URI'] = '/my-voelgoed/subscriptions/';
$items = $rows('vsbrow');
check(($items[0]['manage'] ?? '') === $sub['actions']['manage']['url'], 'native management URL');
check(($items[0]['dates'] ?? '') === 'Volgende betaling: 2027-01-01', 'payment date');
$_SERVER['REQUEST_URI'] = '/elsewhere/'; check($rows('vsbrow') === [], 'unrelated route');
$_SERVER['REQUEST_URI'] = '/my-voelgoed/subscriptions/'; $page = 999; check($rows('vsbrow') === [], 'wrong page');
$host = 'http://localhost:10039'; check($provider->prepare_plan_rows($query, 'vsbrow') === $query, 'prototype unchanged');
echo "PASS portable plan rows\n";
