<?php
declare(strict_types=1);

// Isolated source tests. No WordPress database or mail transport.
$hooks = [];
function add_filter($name, $callback, ...$args) { global $hooks; $hooks[$name] = $callback; }
function add_action(...$args) { add_filter(...$args); }
function check(bool $ok, string $label): void {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    echo "PASS $label\n";
}

const OBJECT = 'OBJECT';
class WP_Post {
    public string $post_type = 'page';
    public string $post_status = 'publish';
    public string $post_password = '';
    public function __construct(public int $ID, public int $post_parent) {}
}
$pages = [1 => new WP_Post(1, 0), 2 => new WP_Post(2, 1), 3 => new WP_Post(3, 2), 4 => new WP_Post(4, 0)];
$fields = ['programme_schedule' => 'dated', 'programme_start' => '20270501', 'programme_end' => '20270531'];
$day = '20270501';
$denied = 0;
$preview = false;
$can_edit = false;
function is_preview() { global $preview; return $preview; }
function get_page_by_path($path, ...$args) { return $path === 'programme' ? get_post(1) : null; }
function get_post($id) { global $pages; return $pages[$id] ?? null; }
$route = 2;
function get_queried_object() { return get_post(get_queried_object_id()); }
function get_queried_object_id() { global $route; return $route; }
function wp_get_post_parent_id($id) { return get_post($id)->post_parent; }
function get_field($name, $id) { global $fields; return $fields[$name] ?? null; }
function current_time($format) { global $day; return $day; }
function mysql2date($format, $date) { return $date; }
function is_post_publicly_viewable($post) { return true; }
function pmpro_has_membership_access($id) { global $denied; return $id !== $denied; }

require dirname(__DIR__) . '/fluent-snippets/vg-programme.php';
$location = $hooks['acf/location/rule_match/page_type'];
foreach ([1 => [false, false], 2 => [true, false], 3 => [true, true], 4 => [false, false]] as $id => $expected) {
    foreach (['links', 'edition'] as $i => $group) {
        $actual = $location(false, ['value' => 'vg_programme'], ['post_id' => $id], ['key' => 'group_vg_programme_' . $group]);
        check($actual === $expected[$i], "Page $id $group field visibility");
    }
}
foreach (['20270430' => 'Binnekort', '20270501' => 'Aan die gang', '20270531' => 'Aan die gang', '20270601' => 'Afgeloop'] as $date => $label) {
    $day = (string) $date;
    check(str_starts_with(vg_programme_period(3), $label), "Edition date $date");
}
$fields['programme_end'] = '20270430';
check(!vg_programme_visible(3), 'Reversed dates excluded');
$_POST['acf'] = ['field_vg_programme_schedule' => 'dated', 'field_vg_programme_start' => '20270501'];
check($hooks['acf/validate_value/key=field_vg_programme_end'](true, '20270430') !== true, 'Editor rejects reversed dates');
$fields['programme_schedule'] = 'evergreen';
check(vg_programme_visible(3) && vg_programme_period(3) === 'Deurlopend', 'Evergreen ignores stale dates');
$pages[2]->post_status = 'draft';
check(!vg_programme_visible(3), 'Draft parent suppresses published child');
$pages[2]->post_status = 'publish';
$pages[2]->post_password = 'protected';
check(!vg_programme_visible(3), 'Protected parent suppresses child');
$pages[2]->post_password = '';
$denied = 2;
check(!vg_programme_visible(3), 'Inherited PMPro restriction');
$denied = 0;
$pages[5] = new WP_Post(5, 4);
$denied = 4;
check(!vg_programme_visible(5), 'Ordinary application child respects denied ancestor');
$denied = 0;
$pages[4]->post_status = 'draft';
check(!vg_programme_visible(5), 'Ordinary application child respects unpublished ancestor');
$pages[4]->post_status = 'publish';
$query = $hooks['bricks/posts/query_vars'];
check($query([], [], 'vgprlp')['post__in'] === [0], 'Empty relationships never query all posts');
$fields['programme_application'] = [5];
$denied = 4;
check($query([], [], 'vgpapp')['post__in'] === [0], 'Application shelf excludes child of denied ancestor');
$denied = 0;
check($query(['x' => 1], [], 'other') === ['x' => 1], 'Other Bricks loops unchanged');
$topics = $hooks['bricks/terms/query_vars'];
check($topics([], [], 'vgptop')['include'] === [0], 'Empty topics restrict the term query');
$fields['programme_topics'] = [23, 21];
check($topics([], [], 'vgptop')['include'] === [23, 21], 'Selected topics restrict the term query');
check($topics(['include' => [17]], [], 'other')['include'] === [17], 'Other term loops unchanged');
$pages[15] = new WP_Post(15, 0);
$pages[16] = new WP_Post(16, 0);
$pages[17] = new WP_Post(17, 0);
foreach ([15, 16, 17] as $id) { $pages[$id]->post_type = 'post'; }
$fields['programme_resources'] = [17, 15, 16];
$denied = 15;
$ordered = $query([], [], 'vgprlp');
check($ordered['post__in'] === [17, 16] && $ordered['orderby'] === 'post__in',
    'Resource shelf preserves selection order after access filtering');
$denied = 0;
$tree = json_decode(file_get_contents(__DIR__ . '/programme.json'), true, flags: JSON_THROW_ON_ERROR);
$elements = array_column($tree, null, 'id');
check(count($tree) === count($elements), 'Unique Bricks element IDs');
foreach ($tree as $element) {
    if ($element['parent'] && !in_array($element['id'], $elements[$element['parent']]['children'], true)) {
        throw new RuntimeException('Broken template parent');
    }
}
check(!str_contains(json_encode($tree), 'programme_communications'), 'Internal templates absent from public markup');

function masteriyo_get_course($id) {
    return new class {
        public function is_visible() { global $listed; return $listed; }
    };
}
function get_the_terms($id, $taxonomy) { global $terms; return $terms; }
function wp_list_pluck($items, $key) { return array_column($items, $key); }
$pages[8] = new WP_Post(8, 0);
$pages[8]->post_type = 'mto-course';
$fields['programme_resources'] = [8];
$listed = false;
$terms = false;
check($query([], [], 'vgprlp')['post__in'] === [0], 'Hidden Masteriyo course excluded');
$listed = true;
check($query([], [], 'vgprlp')['post__in'] === [8], 'Visible Masteriyo course linked');
$terms = [(object) ['name' => 'exclude-from-catalog']];
check($query([], [], 'vgprlp')['post__in'] === [0], 'Masteriyo catalogue term takes precedence');
function current_user_can($cap, ...$args) { global $can_edit; return $cap === 'edit_post' && $can_edit; }
$terms = false;
$pages[2]->post_status = 'draft';
$preview = true;
check(!vg_programme_visible(2), 'Draft remains invisible to voting eligibility');
check($query([], [], 'vgprlp')['post__in'] === [0], 'Unauthorised draft preview has no relationships');
$can_edit = true;
check($query([], [], 'vgprlp')['post__in'] === [8], 'Authorised draft preview shows visible relationships');
$listed = false;
check($query([], [], 'vgprlp')['post__in'] === [0], 'Draft preview excludes hidden relationship targets');
$preview = false;
check($query([], [], 'vgprlp')['post__in'] === [0], 'Draft outside preview has no relationships');
$can_edit = false;
$save = $hooks['acf/pre_update_value'];
check($save(null, [123], 2, ['key' => 'field_vg_programme_communications']) === false, 'Unauthorised draft CRM edit blocked');

function get_post_ancestors($page) {
    $ids = [];
    while ($page->post_parent) {
        $ids[] = $page->post_parent;
        $page = get_post($page->post_parent);
    }
    return $ids;
}
function is_page() { return get_queried_object()->post_type === 'page'; }
function is_singular($type) { return get_queried_object()->post_type === $type; }
function status_header($status) { $GLOBALS['status'] = $status; }
function nocache_headers() { $GLOBALS['private'] = true; }
$wp_query = new class {
    public bool $blocked = false;
    public function set_404() { $this->blocked = true; }
};
function visit(int $id, bool $blocked, string $label): void {
    global $route, $hooks, $wp_query, $status, $private;
    $route = $id;
    $status = 200;
    $private = $wp_query->blocked = false;
    $hooks['template_redirect']();
    check($wp_query->blocked === $blocked && $status === ($blocked ? 404 : 200)
        && (!$blocked || $private), $label);
}

$pages[6] = new WP_Post(6, 3);
$pages[7] = new WP_Post(7, 6);
check(vg_programme_role($pages[6]) === '', 'Application has no editorial role');
visit(6, true, 'Direct application route under draft programme');
$pages[2]->post_status = 'private';
visit(7, true, 'Deep resource route under private programme');
$pages[2]->post_status = 'publish';
$pages[3]->post_password = 'protected';
visit(6, true, 'Published application under password-protected edition');
$pages[3]->post_password = '';
$denied = 3;
visit(7, true, 'PMPro denies edition above nested resource');
$preview = true;
visit(7, true, 'Preview without edit permission remains blocked');
$can_edit = true;
visit(7, false, 'Authorised preview');
$preview = $can_edit = false;
$denied = 4;
visit(5, false, 'Unrelated hierarchy unaffected');
check(!$private, 'Unrelated Page cache policy unchanged');
visit(7, false, 'Accessible nested resource');
$denied = 0;

function wc_get_product($id) {
    return new class {
        public function is_visible() { return $GLOBALS['product_visible']; }
    };
}
$episode = array_column(json_decode(file_get_contents(__DIR__ . '/../foundation/episode.json'),
    true, flags: JSON_THROW_ON_ERROR), null, 'id');
$loop = (object) ['element_id' => 'sgrins', 'object_type' => $episode['sgrins']['settings']['query']['objectType']];
$section = (object) ['id' => $episode['sgrcon']['parent']];
check($episode['086e4c']['cid'] === '3edc57' && $episode['086e4c']['parent'] === $loop->element_id,
    'Related card receives all its fields inside the filtered loop');
foreach ([10 => 'uitsending', 11 => 'post', 12 => 'product', 13 => 'tc_events', 14 => 'post'] as $id => $type) {
    $pages[$id] = new WP_Post($id, 0);
    $pages[$id]->post_type = $type;
}
$fields['broadcast_related_content'] = [11, 12, 13, 14, 8, 999, 0, -11, 'bad', 4];
$listed = $product_visible = true;
visit(10, false, 'Episode route');
check($private && DONOTCACHEPAGE, 'Viewer-dependent episode response is private');
$render = $hooks['bricks/element/render'];
$run = $hooks['bricks/query/run'];
$cards = static fn() => $run($GLOBALS['fields']['broadcast_related_content'], $loop);
check($render(true, $section) && !$render(false, $section) && $cards() === [11, 12, 13, 14, 8],
    'Eligible cards in editorial order only, no invalid or deleted targets');
$product_visible = false;
$terms = [(object) ['name' => 'exclude-from-catalog']];
$pages[13]->post_password = 'protected';
$denied = 14;
foreach (['draft', 'pending', 'future', 'private', 'trash'] as $statusName) {
    $pages[11]->post_status = $statusName;
    check(!$render(true, $section) && $cards() === [], "$statusName plus restricted targets hide section and cards");
}
$denied = 0;
check($render(true, $section) && $cards() === [14], 'Eligible viewer sees only allowed card');
$fields['broadcast_related_content'] = [];
check(!$render(true, $section) && $cards() === [], 'Empty relationship hides heading and section');
check($run([11], (object) ['element_id' => 'other', 'object_type' => 'post']) === [11],
    'Unrelated loop unchanged');
