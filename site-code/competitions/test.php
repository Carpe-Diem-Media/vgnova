<?php
declare(strict_types=1);

// Isolated rule checks. The local WordPress journey covers real ACF, Bricks and Woo queries.
class WP_Post {
    public string $post_status = 'publish';
    public string $post_password = '';
    public function __construct(public int $ID, public string $post_type) {}
}
$hooks = [];
function add_filter($name, $fn, ...$unused) { global $hooks; $hooks[$name] = $fn; }
function add_action(...$args) { add_filter(...$args); }
function check($ok, $name) {
    if (!$ok) {
        throw new RuntimeException($name);
    }
    echo "PASS $name\n";
}
function get_post($id) { global $posts; return $posts[$id] ?? null; }
function get_post_status($id) { return get_post($id)->post_status; }
function get_queried_object_id() { return 1; }
function get_field($key, $id, $format = true) { global $fields; return $fields[$id][$key] ?? false; }
function current_time($format) { global $now; return $now; }
function esc_html($text) { return htmlspecialchars($text); }
function is_post_publicly_viewable($post) { return true; }
function pmpro_has_membership_access($id) { global $denied; return $denied !== $id; }
function wc_get_product($id) {
    return new class {
        public function is_visible() { global $visible; return $visible; }
        public function is_purchasable() { global $purchasable; return $purchasable; }
        public function is_in_stock() { global $stock; return $stock; }
    };
}
require dirname(__DIR__) . '/fluent-snippets/vg-competition.php';
$denied = 0;
$visible = $stock = $purchasable = true;
$posts = [1 => new WP_Post(1, 'page'), 2 => new WP_Post(2, 'kompetisie'),
    3 => new WP_Post(3, 'product'), 4 => new WP_Post(4, 'product'), 5 => new WP_Post(5, 'kompetisie')];
$fields[1] = ['campaign_enabled' => true, 'campaign_editions' => [2, 5],
    'campaign_vip' => [3], 'campaign_offers' => [3, 4]];
$fields[2] = ['competition_start' => '2027-01-01 08:00:00', 'competition_end' => '2027-02-01 17:00:00',
    'competition_release' => true, 'competition_result' => 'A & B', 'competition_prize' => 'Prys',
    'competition_version' => '1.0', 'competition_rules' => 'Reëls', 'competition_selection' => 'draw',
    'competition_channels' => ['product', 'booking'], 'competition_products' => [4], 'competition_entry_mode' => 'both'];
$fields[5] = $fields[2];
$posts[5]->post_status = 'draft';
$query = static fn($loop) => $hooks['bricks/posts/query_vars']([], [], $loop)['post__in'];
foreach (['2027-01-01 07:59:59' => 'upcoming', '2027-01-01 08:00:00' => 'open',
    '2027-02-01 16:59:59' => 'open', '2027-02-01 17:00:00' => 'result'] as $now => $expected) {
    check(vg_competition_stage(2) === $expected, "Window $now $expected");
    check(vg_competition_labels('{vg_comp_result}', $posts[2]) === ($expected === 'result' ? 'A &amp; B' : ''), 'Result embargo and escaping');
}
$fields[2]['competition_release'] = false;
check(vg_competition_stage(2) === 'closed', 'Withdrawal leaves a closed edition');
check(vg_competition_labels('{vg_comp_result}', $posts[2]) === '' && $query('v89cmp') === [2],
    'Withdrawn announcement is hidden while the edition remains discoverable');
$fields[1]['campaign_offers'] = [];
$posts[2]->post_status = 'draft';
check($query('v89cmp') === [0] && $query('v89off') === [0],
    'Withdrawn edition and its inherited offer disappear from the campaign');
$posts[2]->post_status = 'publish';
$fields[1]['campaign_offers'] = [3, 4];
check(vg_competition_stage(5) === 'draft', 'Draft never released');
check($query('v89cmp') === [2], 'Closed edition remains discoverable, draft excluded');
check(vg_competition_labels('{vg_comp_stock}', $posts[3]) === 'Beskikbaar', 'In-stock purchasable VIP is available');
$purchasable = false;
check(vg_competition_labels('{vg_comp_stock}', $posts[3]) === 'Nie beskikbaar nie', 'In-stock VIP can be unavailable for purchase');
check($query('v89cmp') === [2], 'Unavailable VIP leaves competition placement intact');
$stock = false;
check($query('v89vip') === [3] && vg_competition_labels('{vg_comp_stock}', $posts[3]) === 'Uitverkoop', 'Product owns availability');
check($query('v89cmp') === [2], 'Sold-out VIP does not remove edition');
check($query('v89off') === [4], 'An offer appears only once');
$fields[1]['campaign_offers'] = [];
check($query('v89off') === [4], 'Edition owns promotional product reference');
$denied = 2;
check($query('v89cmp') === [0] && $query('v89off') === [0], 'No inherited disclosure of protected offers');
$denied = 0;
$posts[2]->post_password = 'protected';
check($query('v89cmp') === [0], 'Passworded competition hidden');
$posts[2]->post_password = '';
$visible = false;
check($query('v89vip') === [0], 'Hidden products excluded');
$fields[1]['campaign_enabled'] = false;
check($query('v89cmp') === [0], 'Inactive placement has no fallback records');
$save = $hooks['wp_insert_post_data'];
$record = ['post_type' => 'kompetisie', 'post_status' => 'publish'];
check($save($record, ['ID' => 2]) === $record, 'Completed draft can publish');
check($save($record, [])['post_status'] === 'draft', 'Save a draft first');
$fields[2]['competition_end'] = $fields[2]['competition_start'];
check($save($record, ['ID' => 2])['post_status'] === 'draft', 'Invalid interval cannot publish');
$record['post_type'] = 'kompetisie_entry';
check($save($record, ['ID' => 2])['post_status'] === 'draft', 'Entry cannot be made public');
$record['post_type'] = 'post';
check($save($record, []) === $record, 'Unrelated publication unchanged');
check($hooks['acf/pre_update_value'](null, 7, 2, ['key' => 'field_vg_competition_form']) === false, 'No provider means no form write');
$fields[2]['competition_end'] = '2027-05-30 12:00:00';
$record = ['post_type' => 'kompetisie', 'post_status' => 'future'];
check($save($record, ['ID' => 2]) === $record, 'Valid scheduling preserved');
$_POST['acf'] = ['field_vg_competition_rules' => '  '];
check($save($record, ['ID' => 2])['post_status'] === 'draft', 'Cannot schedule while removing rules');
$_POST['acf'] = ['field_vg_competition_end' => '2025-01-01 00:00:00'];
check($save($record, ['ID' => 2])['post_status'] === 'draft', 'Submitted window supersedes stored dates');
$future = $hooks['voelgoed/platform_core/future_post_can_publish'];
check($future(true, 2, $posts[2]) === true, 'Complete saved edition passes scheduled check');
check($future(false, 2, $posts[2]) === false, 'Earlier publication veto survives');
$fields[2]['competition_rules'] = '';
$_POST['acf'] = ['field_vg_competition_rules' => 'Unsaved rules'];
check($save($record, ['ID' => 2])['post_status'] === 'draft', 'Unsaved rules cannot qualify a scheduled draft');
$record['post_status'] = 'publish';
check($save($record, ['ID' => 2])['post_status'] === 'draft', 'Unsaved rules cannot qualify immediate publication');
check($future(true, 2, $posts[2]) === false, 'Missing saved rules block cron even when submitted');
check($future(true, 3, $posts[3]) === true, 'Unrelated scheduled posts pass through');
check(!vg_competition_public(2), 'Incomplete edition not advertised after cron publication');
$campaign = json_decode(file_get_contents(__DIR__ . '/campaign.json'), true, flags: JSON_THROW_ON_ERROR);
$link = array_column($campaign, null, 'id')['vcbook'];
$conditions = $link['settings']['_conditions'];
check(count($conditions) === 1 && array_column($conditions[0], 'dynamic_data') === ['{acf_campaign_enabled}', '{acf_campaign_booking}'], 'Booking requires both an active placement and a configured link');

// Reopen a fictional draft. ACF persistence and the provider catalogue are in memory.
unset($_POST['acf']);
class FictionalForms {
    public static function select($columns) { return new self(); }
    public function get() {
        return [(object) ['id' => 71, 'title' => 'Toetsvorm'], (object) ['id' => 72, 'title' => 'Ander vorm']];
    }
}
class FictionalFormAccess {
    public static function hasPermission($permission, $id) {
        return $permission === 'fluentform_forms_manager' && $id === 71;
    }
}
class_alias(FictionalForms::class, FluentForm\App\Models\Form::class);
class_alias(FictionalFormAccess::class, FluentForm\App\Modules\Acl\Acl::class);

$group = json_decode(file_get_contents(__DIR__ . '/../acf-json/group_vg_competition_edition.json'), true, flags: JSON_THROW_ON_ERROR);
$editionFields = array_column($group['fields'], null, 'name');
$form = $editionFields['competition_form'];
$prepare = $hooks['acf/prepare_field/key=' . $form['key']];
$update = $hooks['acf/pre_update_value'];
check($form['type'] === 'select' && !$form['multiple'] && $form['return_format'] === 'value'
    && $prepare($form)['choices'] === [71 => 'Toetsvorm'], 'Editor can select only a managed form');
check($update(null, '72', 5, $form) === false, 'An unmanaged form cannot be linked');

$selection = $editionFields['competition_selection'];
check(isset($selection['choices']['panel']), 'Panel is a native edition choice');
$_POST['acf'] = [$form['key'] => '71', $selection['key'] => 'panel'];
$draft = $save(['post_type' => 'kompetisie', 'post_status' => 'draft'], ['ID' => 5]);
$posts[5]->post_status = $draft['post_status'];
foreach ([$form, $selection] as $field) {
    $value = $_POST['acf'][$field['key']];
    check($update(null, $value, 5, $field) === null, "ACF may save {$field['name']}");
    $fields[5][$field['name']] = $value;
}
unset($_POST['acf']);
$reopened = $prepare($form + ['value' => get_field($form['name'], 5, false)]);
check($reopened['value'] === '71' && $reopened['choices'][$reopened['value']] === 'Toetsvorm'
    && get_field('competition_selection', 5) === 'panel' && vg_competition_complete(5),
    'Reopened complete draft retains the managed form and panel choice');

$posts[6] = new WP_Post(6, 'kompetisie_entry');
$fields[6]['parent_kompetisie'] = 5;
$entry = $save(['post_type' => 'kompetisie_entry', 'post_status' => 'future'], ['ID' => 6]);
$posts[6]->post_status = $entry['post_status'];
check(get_field('parent_kompetisie', 6) === 5 && $entry['post_status'] === 'draft'
    && !vg_competition_public(6), 'Linked entry stays internal when scheduled');
$fields[1]['campaign_enabled'] = true;
// Retain a prior placement. The campaign picker only offers published editions.
$fields[1]['campaign_editions'] = [5];
$visible = true;
check($posts[5]->post_status === 'draft' && !vg_competition_public(5)
    && vg_competition_labels('{vg_comp_result}', $posts[5]) === ''
    && $query('v89cmp') === [0] && $query('v89off') === [0],
    'Reopening exposes no edition, result or inherited product on the campaign');

$archive = json_decode(file_get_contents(__DIR__ . '/archive.json'), true, flags: JSON_THROW_ON_ERROR);
$card = array_column($archive, null, 'id')['vgcolo'];
check($card['settings']['hasLoop'] && $card['settings']['query']['post_status'] === ['publish'],
    'Native archive loop requests published records only');
