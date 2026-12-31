<?php
declare(strict_types=1);
$base = dirname(__DIR__) . '/includes/';
foreach (['Contracts/DashboardAction.php','Contracts/DashboardCard.php','Config/AfrikaansLabels.php','Dashboard/DashboardContext.php','Dashboard/DashboardRegistry.php'] as $file) require $base . $file;
require dirname(__DIR__) . '/includes/Bricks/DashboardQueryProvider.php';
use Voelgoed\PlatformCore\Bricks\DashboardQueryProvider;
use Voelgoed\PlatformCore\Bricks\DashboardDynamicData;
use Voelgoed\PlatformCore\Dashboard\DashboardRegistry;
define('OBJECT', 'OBJECT');
if (! getenv('TEST_NO_PRIVATE')) define('DONOTCACHEPAGE', true);
function home_url() { return $GLOBALS['host']; }
function is_admin() { return false; }
function get_current_user_id() { return $GLOBALS['uid']; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function get_queried_object_id() { return $GLOBALS['page']; }
function get_page_by_path($path, $output, $type) { return $GLOBALS['pages'][$path] ?? null; }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES); }
function wp_date($format, $timestamp = null) { return $timestamp ? gmdate($format, $timestamp) : '2026-12-27'; }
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
        if ($view === 'tickets' || $view === 'learning') {
            $item = $view === 'tickets'
                ? ['event_title'=>'A & B', 'group'=>'upcoming', 'event_date'=>'2027-01-01', 'status_label'=>'Betaal',
                   'event_url'=>home_url().'/event/', 'actions'=>['order'=>['url'=>home_url().'/order/']]]
                : ['title'=>'A & B', 'completion_label'=>'50%', 'actions'=>[]];
            if ($id === 7) {
                $item['actions'] += $view === 'tickets'
                    ? ['download'=>['url'=>home_url().'/ticket/']]
                    : ['open'=>['label'=>'Open','url'=>home_url().'/course/'],
                       'next-lesson'=>['label'=>'Volgende','url'=>home_url().'/lesson/'],
                       'certificate'=>['url'=>home_url().'/certificate/']];
            }
            return ['visible'=>true, 'availability'=>'available', 'items'=>[$item], 'content_state'=>'populated'];
        }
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
foreach (['tickets'=>['vtkrow',503], 'learning'=>['vglrow',504]] as $view=>[$row,$page]) {
    $pages['my-voelgoed/'.$view] = (object)['ID'=>$page,'post_parent'=>500];
    $_SERVER['REQUEST_URI'] = '/my-voelgoed/'.$view.'/';
    $recipe = json_decode(file_get_contents(dirname(__DIR__, 2).'/site-code/dashboard/'.$view.'.json'), true, 512, JSON_THROW_ON_ERROR);
    $settings = array_column($recipe['append'], 'settings', 'id')[$row];
    unset($settings['query']['objectType']);
    if ($view === 'learning') $learningSettings = $settings;
    $read = fn() => $provider->prepare_plan_rows($settings, $row)['query']['arrayItems'];
    $uid = 7;
    $item = $read()[0];
    check($item['title'] === 'A &amp; B', 'escaped title');
    if ($view === 'tickets') {
        check($item['download'] === home_url().'/ticket/' && $item['order'] === home_url().'/order/' && $item['event'] === home_url().'/event/', 'native destinations');
    } else {
        check($item['url'] === home_url().'/lesson/' && $item['certificate'] === home_url().'/certificate/', 'lesson precedence');
    }
    $uid = 8;
    $other = $read()[0];
    check($view === 'tickets' ? $other['download'] === '' : ($other['url'] === '' && $other['certificate'] === ''), 'withheld actions');
    $uid = 0; check($read() === [], 'guest');
    $uid = 9; check($read() === [], 'provider unavailable');
    $uid = 7; check($read()[0] === $item, 'owner restored');
    $page = 999; check($read() === [], 'wrong page');
}
// Exercise the saved learning loop with the release service, including a
// still-active enrolment whose lesson permission has been withdrawn.
require_once $base . 'Contracts/DashboardServiceInterface.php';
foreach (['LearningService', 'MembershipService', 'SubscriptionService', 'CommerceService', 'TicketService', 'MemberAreaService'] as $class) {
    require_once $base . "Services/$class.php";
}
$learner = new class {
    public bool $allowed = true;
    public function user_courses(int $user_id): array
    {
        return [[
            'course_id' => 301, 'user_id' => $user_id, 'status' => 'active',
            'course' => ['title' => 'Kursus', 'url' => '/course/'],
        ]];
    }
    public function is_enrolled(int $course_id, int $user_id): bool { return true; }
    public function can_start_course(int $course_id, int $user_id): bool { return $this->allowed; }
    public function course_progress(int $course_id, int $user_id): array
    {
        return ['percentage' => 50, 'next_lesson_url' => '/lesson/'];
    }
};
$service = new \Voelgoed\PlatformCore\Services\LearningService($learner);
$page = 504;
$uid = 7;
$_SERVER['REQUEST_URI'] = '/my-voelgoed/learning/';
$readLearning = static function () use ($service, $learningSettings) {
    // Each request has its own registry and card cache.
    $registry = new \Voelgoed\PlatformCore\Dashboard\DashboardRegistry(['learning' => $service]);
    return (new DashboardQueryProvider($registry))->prepare_plan_rows($learningSettings, 'vglrow')['query']['arrayItems'];
};
check(($readLearning()[0]['url'] ?? '') === '/lesson/', 'permitted lesson');
$learner->allowed = false;
$denied = $readLearning();
check(count($denied) === 1 && $denied[0]['progress'] === '50% voltooi', 'retain progress after denial');
check($denied[0]['url'] === '' && $denied[0]['label'] === '', 'no lesson or open fallback after denial');
$learner->allowed = true;
check(($readLearning()[0]['url'] ?? '') === '/lesson/', 'permission restored');

$host = 'http://localhost:10039'; check($provider->prepare_plan_rows($query, 'vsbrow') === $query, 'prototype unchanged');
// Load the synthetic providers only after checking the missing PMPro action.
require $base . 'Bricks/DashboardDynamicData.php';
if (!function_exists('pmpro_url')) {
    function pmpro_url($page, $query) { return "/account/$page/?$query"; }
}
function is_page($id) { return get_queried_object_id() === $id; }
$pages['my-voelgoed/membership']->ID = 1156;
$pages['my-voelgoed/subscriptions']->ID = 1157;
function add_filter($hook, $callback) { $GLOBALS['hooks'][$hook] = $callback; }
function pmpro_getMembershipLevelsForUser($id) { return $id === 7 ? $GLOBALS['levels'] : []; }
function wcs_get_users_subscriptions($id) { return [$GLOBALS['subscription']]; }
function verify(bool $result, string $message): void {
    if (!$result) throw new RuntimeException($GLOBALS['scenario'] . ': ' . $message);
}

$subscription = new class {
    public string $status;
    public function get_user_id() { return 7; }
    public function get_id() { return 42; }
    public function get_status() { return $this->status; }
    public function get_date() { return '2027-02-01'; }
    public function get_view_order_url() { return '/my-account/view-subscription/42/'; }
};
$access = new class {
    public function resolve($programme) {
        return ['can_view_hub' => $programme === 'vriendinneklub' && pmpro_getMembershipLevelsForUser(get_current_user_id()) !== []];
    }
};

// Fictional independent groups mapped to the same programme and tier.
$grant = (object) ['ID' => 801, 'name' => 'Goud (komplimentêr)'];
$plan = (object) ['ID' => 802, 'name' => 'Goud'];
foreach (['https://example.test', 'http://localhost:10039'] as $host) {
    foreach ([
        'initial' => [7, [], 'pending', 'Hangende'],
        'joined' => [7, [$plan], 'active', 'Aktief'],
        'overlap' => [7, [$plan, $grant], 'active', 'Aktief'],
        'hold' => [7, [$grant], 'on-hold', 'Op wag'],
        'recovery' => [7, [$grant, $plan], 'active', 'Aktief'],
        'paid through' => [7, [$grant, $plan], 'pending-cancel', 'Kansellasie hangende'],
        'expired plan' => [7, [$grant], 'expired', 'Verstreke'],
        'grant ended' => [7, [], 'expired', 'Verstreke'],
        'return' => [7, [$plan], 'active', 'Aktief'],
        'other viewer' => [8, [], 'active', 'Aktief'],
        'guest' => [0, [], 'active', 'Aktief'],
    ] as $step => [$uid, $levels, $status, $label]) {
        $scenario = "$host $step";
        $subscription->status = $status;
        // Each visit starts with a fresh request-local registry.
        $registry = new DashboardRegistry();
        $tags = new DashboardDynamicData($registry, null, $access);
        $bind = [new DashboardQueryProvider($registry), 'prepare_plan_rows'];
        if ($host === 'http://localhost:10039') {
            require dirname(__DIR__, 2) . '/site-code/fluent-snippets/vg-local-account-plans.php';
            $bind = $hooks['bricks/query/prepare_query_vars_from_settings'];
        }
        $rows = fn($id) => $bind(['query' => ['arrayEditor' => '[]']], $id)['query']['arrayItems'];
        $page = 1156;
        $_SERVER['REQUEST_URI'] = '/my-voelgoed/membership/';
        verify($tags->value_for_field('vg_dashboard_programme') === ($levels ? 'vriendinneklub' : ''), 'programme');
        verify(array_column($rows('vmbrow'), 'title') === array_column($levels, 'name'), 'access rows');
        if (count($levels) === 2) {
            verify($tags->value_for_field('vg_dashboard_membership_summary') === 'Aktiewe lidmaatskap', 'raw levels counted as memberships');
            $actions = array_column($registry->card('membership', $uid)['actions'], 'key');
            verify(in_array('manage', $actions, true) && !in_array('cancel', $actions, true), 'ambiguous cancellation');
        }

        $page = 1157;
        $_SERVER['REQUEST_URI'] = '/my-voelgoed/subscriptions/';
        $billing = $rows('vsbrow');
        if ($uid !== 7) {
            verify($billing === [], 'foreign subscription');
            continue;
        }
        verify(count($billing) === 1 && $billing[0]['status'] === "#42 · $label", 'billing status');
        verify($billing[0]['manage'] === '/my-account/view-subscription/42/', 'native action');
        verify($billing[0]['dates'] === ($status === 'active' ? 'Volgende betaling: 2027-02-01' : ''), 'payment date');
    }
}
echo "PASS portable plan rows and private member journey on portable and local account pages\n";
