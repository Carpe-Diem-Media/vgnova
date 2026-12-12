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
function get_queried_object() { return get_post(2); }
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
