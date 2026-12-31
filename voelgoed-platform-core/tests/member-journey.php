<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Bricks\DashboardDynamicData;
use Voelgoed\PlatformCore\Bricks\DashboardQueryProvider;
use Voelgoed\PlatformCore\Dashboard\DashboardRegistry;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Voelgoed\\PlatformCore\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});

const OBJECT = 'OBJECT';
const DONOTCACHEPAGE = true;
function home_url() { return $GLOBALS['host']; }
function is_admin() { return false; }
function get_current_user_id() { return $GLOBALS['viewer']; }
function is_user_logged_in() { return get_current_user_id() > 0; }
function is_page($id) { return get_queried_object_id() === $id; }
function get_queried_object_id() { return $GLOBALS['page']; }
function get_page_by_path($path) {
    return (object) ['ID' => match ($path) {
        'my-voelgoed' => 1100,
        'my-voelgoed/membership' => 1156,
        'my-voelgoed/subscriptions' => 1157,
    }, 'post_parent' => 1100];
}
function add_filter($hook, $callback) { $GLOBALS['hooks'][$hook] = $callback; }
function esc_html($value) { return htmlspecialchars($value); }
function wp_date($format, $timestamp = null) { return $timestamp ? gmdate($format, $timestamp) : '2026-12-31'; }
function pmpro_getMembershipLevelsForUser($id) { return $id === 7 ? $GLOBALS['levels'] : []; }
function pmpro_url($page, $query) { return "/account/$page/?$query"; }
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
    ] as $step => [$viewer, $levels, $status, $label]) {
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
            $actions = array_column($registry->card('membership', $viewer)['actions'], 'key');
            verify(in_array('manage', $actions, true) && !in_array('cancel', $actions, true), 'ambiguous cancellation');
        }

        $page = 1157;
        $_SERVER['REQUEST_URI'] = '/my-voelgoed/subscriptions/';
        $billing = $rows('vsbrow');
        if ($viewer !== 7) {
            verify($billing === [], 'foreign subscription');
            continue;
        }
        verify(count($billing) === 1 && $billing[0]['status'] === "#42 · $label", 'billing status');
        verify($billing[0]['manage'] === '/my-account/view-subscription/42/', 'native action');
        verify($billing[0]['dates'] === ($status === 'active' ? 'Volgende betaling: 2027-02-01' : ''), 'payment date');
    }
}
echo "PASS private member journey on portable and local account pages\n";
