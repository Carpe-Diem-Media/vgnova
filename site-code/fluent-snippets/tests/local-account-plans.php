<?php
namespace Voelgoed\PlatformCore\Dashboard {
    final class DashboardRegistry {
        public function card($key, $id) {
            if (!$id || $id !== $GLOBALS['uid']) throw new \Exception('Wrong customer');
            return $GLOBALS['cards'][$id][$key];
        }
    }
}
namespace {
    function home_url() { return 'http://localhost:10039'; }
    function is_admin() { return false; }
    function is_page($id) { return $id === $GLOBALS['page']; }
    function is_user_logged_in() { return get_current_user_id() > 0; }
    function get_current_user_id() { return $GLOBALS['uid']; }
    function esc_html($s) { return htmlspecialchars($s); }
    function wp_date($format) { return '2026-12-26'; }
    function add_filter($hook, $callback, $priority, $args) { $GLOBALS['hooks'][$hook] = $callback; }
    function check_plan($result) {
        if (!$result) throw new Exception('Unexpected account data at ' . debug_backtrace()[0]['line']);
    }
    require dirname(__DIR__) . '/vg-local-account-plans.php';
    $bind = $hooks['bricks/query/prepare_query_vars_from_settings'];
    $render = $hooks['bricks/element/render'];
    $query = ['query'=>['arrayEditor'=>'[]']];
    $rows = fn($id) => $bind($query, $id)['query']['arrayItems'];
    $uid = 7;
    $page = 1156;
    $card = ['visible'=>true, 'availability'=>'available'];
    $level = ['level_name'=>'A & B', 'status_label'=>'Aktief','start_date'=>'2026-01-01',
        'expiry_date'=>'','actions'=>['cancel'=>['url'=>'/cancel/']]];
    $sub = ['product_name'=>'Toets','subscription_id'=>'42','status'=>'active','status_label'=>'Aktief',
        'next_payment_date'=>'2027-01-01','actions'=>['manage'=>['url'=>'/manage/'],'renew'=>['url'=>'/pay/']]];
    $cards[7]['membership'] = $card + ['items'=>[$level]];
    $cards[7]['subscriptions'] = $card + ['items'=>[$sub,
        array_replace($sub,['status'=>'cancelled','status_label'=>'Gekanselleer','actions'=>[]]),
        array_replace($sub,['next_payment_date'=>'-']), array_replace($sub,['next_payment_date'=>'2020-01-01'])]];
    check_plan($rows('vmbrow') === []);
    define('DONOTCACHEPAGE', true);
    check_plan($bind($query,'other') === $query && $rows('vsbrow') === []);
    check_plan($rows('vmbrow') === [['title'=>'A &amp; B','status'=>'Aktief','dates'=>'Vanaf 2026-01-01']]);
    check_plan(!$render(true,(object)['id'=>'vgs105']) && $render(true,(object)['id'=>'other']));
    $page = 1157;
    check_plan($rows('vmbrow') === []);
    $items = $rows('vsbrow');
    check_plan($items[0] === ['title'=>'Toets','status'=>'#42 · Aktief','dates'=>'Volgende betaling: 2027-01-01','manage'=>'/manage/']);
    check_plan($items[1]['manage'] === '' && array_column(array_slice($items,1),'dates') === ['','','']);
    $cards[8]['subscriptions'] = array_replace($cards[7]['subscriptions'],['availability'=>'unavailable']);
    $cards[9]['subscriptions'] = $card + ['items'=>[]];
    foreach ([8,9,0] as $uid) check_plan($rows('vsbrow') === []);
    echo "PASS membership and subscription isolation, actions, dates and availability\n";
}
