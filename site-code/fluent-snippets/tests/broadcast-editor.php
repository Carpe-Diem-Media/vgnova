<?php
declare(strict_types=1);

// VGN-87. Run the real validation and publication hooks against one in-memory
// record. WordPress persistence and Bricks rendering still need a runtime trial.
function check(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
function source_json(string $path): array {
    return json_decode(file_get_contents(dirname(__DIR__, 2) . "/$path.json"), true, flags: JSON_THROW_ON_ERROR);
}
function add_filter($name, $callback) { $GLOBALS['hooks'][$name] = $callback; }
function add_action($name, $callback) { add_filter($name, $callback); }
function acf_get_validation_errors() { return $GLOBALS['errors']; }
function acf_add_validation_error($key, $message) { $GLOBALS['errors'][] = $message; }
class WP_Error {
    public function __construct(public string $code, string $message, array $data) {}
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_list_pluck($items, $key) { return array_column($items, $key); }
function get_term($id, $taxonomy) {
    $slug = $GLOBALS['terms'][$taxonomy][$id] ?? null;
    return $slug ? (object) ['term_id' => $id, 'slug' => $slug] : null;
}
function get_term_meta($id, $key, $single) { return $GLOBALS['termMeta'][$id][$key] ?? ''; }
function wp_get_object_terms($id, $taxonomy, $args) { return $GLOBALS['assigned'][$id][$taxonomy] ?? []; }
function get_field($name, $id, $format = true) { return $GLOBALS['meta'][$id][$name] ?? false; }

require dirname(__DIR__) . '/vg-broadcast.php';
$cpt = source_json('acf-json/post_type_uitsending');
check($cpt['active'] && $cpt['rewrite']['slug'] === 'voelgoed-live' && !$cpt['rewrite']['with_front'],
    'Keep the native episode permalink base');
$group = source_json('acf-json/group_vg_broadcast_episode');
$fields = array_column($group['fields'], null, 'key');
$terms = [
    'broadcast_series' => [11 => 'toetsreeks'],
    'broadcast_season' => [12 => 'toetsreeks-s2', 13 => 'ander-reeks-s1'],
    'broadcast_channel' => [14 => 'live'],
    'broadcast_type' => [15 => 'video'],
    'content_topic' => [16 => 'self'],
];
$termMeta = [11 => ['series_channel' => 'live'], 12 => ['season_series' => '11', 'season_number' => '2'],
    13 => ['season_series' => '17']];
$guest = ['ID' => 18, 'post_type' => 'person', 'post_status' => 'publish', 'post_password' => ''];
$id = 19;
$input = ['ID' => $id];
$post = ['post_type' => $cpt['post_type'], 'post_status' => 'draft', 'post_name' => 'toetsepisode'];
$save = $hooks['wp_insert_post_data'];
$validate = $hooks['acf/validate_save_post'];
$errors = [];
$_POST = ['post_ID' => $id, 'acf' => [
    'field_vg_broadcast_series' => '11', 'field_vg_broadcast_season' => '13',
    'field_vg_broadcast_channel' => ['14'], 'field_vg_broadcast_type' => ['15'],
    'field_vg_broadcast_episode_number' => '1', 'field_vg_broadcast_guests' => [(string) $guest['ID']],
    'field_vg_broadcast_state' => 'replay', 'field_vg_broadcast_start_at' => '2026-12-01 10:00:00',
]];
$validate();
check($errors === ['Choose a season belonging to this series.'], 'Reject another series’ season');
$errors = [];
$_POST['acf']['field_vg_broadcast_season'] = '12';
$validate();
check(!$errors && $save($post, $input) === $post, 'Allow the corrected draft');

// Model ACF term storage separately from ordinary fields. The shared Topic
// comes from the native WordPress taxonomy selector, outside the ACF payload.
$assigned[$id]['content_topic'] = [16];
foreach ($_POST['acf'] as $key => $value) {
    $field = $fields[$key];
    if ($field['type'] === 'taxonomy') {
        check($field['save_terms'] && $field['load_terms'], "Round-trip native terms for $key");
        $assigned[$id][$field['taxonomy']] = array_map('intval', (array) $value);
    } else {
        $meta[$id][$field['name']] = $value;
    }
}
$_POST = [];
check(vg_broadcast_error($id) === '', 'Reopen using saved classifications alone');
$season = $assigned[$id]['broadcast_season'][0];
check(get_term_meta($season, 'season_number', true) === '2' && get_field('broadcast_episode_number', $id) === '1',
    'Episode one belongs to season two');
$credit = $fields['field_vg_broadcast_guests'];
check($credit['type'] === 'relationship' && $credit['post_type'] === ['person'] && $credit['return_format'] === 'id'
    && get_field('broadcast_guests', $id) === ['18'], 'Reopen the existing Mense guest by ID');

$request = new class($id) {
    public function __construct(private int $id) {}
    public function get_param($name) { return $name === 'id' ? $this->id : null; }
};
$publish = (object) ['post_status' => 'publish'];
$rest = $hooks['rest_pre_insert_uitsending'];
$assigned[$id]['broadcast_season'] = [13];
$denied = $rest($publish, $request);
check(is_wp_error($denied) && $denied->code === 'vg_episode_incomplete', 'Reject a mismatched stored season');
$assigned[$id]['broadcast_season'] = [$season];
check($rest($publish, $request) === $publish, 'Allow publication of the saved draft');
$post['post_status'] = 'publish';
check($save($post, $input) === $post, 'Publish the same episode and slug');

$episode = array_column(source_json('foundation/episode'), 'settings', 'id');
$series = array_column(source_json('foundation/series'), 'settings', 'id');
$topic = array_column(source_json('foundation/topic'), 'settings', 'id');
$guests = $episode['sgglop']['query'];
check($guests['post__in'] === ['{acf_broadcast_guests}'] && $guests['post_type'] === [$guest['post_type']]
    && $guests['post_status'] === [$guest['post_status']] && $guests['has_password'] === false,
    'Guest loop uses public Mense credits');
check($episode['vctopc']['text'] === '{post_terms_content_topic}' && $episode['sgdser']['text'] === '{post_terms_broadcast_series}',
    'Link the episode to its native Topic and series');
$state = $series['vb2row']['query']['meta_query'][0];
check($state['key'] === 'broadcast_state' && $state['compare'] === '=' && $state['value'] === get_field('broadcast_state', $id),
    'The saved replay qualifies for the series replay loop');
check($series['vbssea']['filterTaxonomy'] === 'broadcast_season' && $series['vbssea']['filterQueryId'] === 'srelo1',
    'Filter series history by the saved season');
foreach ([[$series['vb2row'], 'broadcast_series', 11], [$topic['vgtrow'], 'content_topic', 16]] as [$row, $taxonomy, $term]) {
    $clause = $row['query']['tax_query_advanced'][0];
    check($clause['taxonomy'] === $taxonomy && $clause['terms'] === '{term_id}' && $clause['field'] === 'term_id'
        && $clause['operator'] === 'IN' && in_array($term, $assigned[$id][$taxonomy], true), "Match the selected $taxonomy");
}
check($series['vb2lnk']['link']['useDynamicData'] === '{post_url}' && $topic['vgtlnk']['link']['useDynamicData'] === '{post_url}',
    'Both listings use the native episode URL');
$post['post_status'] = 'draft';
$withdrawn = $save($post, $input);
check($withdrawn === $post, 'Withdrawal keeps the record and slug');
foreach ([$series['vb2row'], $series['srelo1'], $topic['vgtrow']] as $row) {
    $query = $row['query'];
    check($query['post_type'] === ['uitsending'] && $query['has_password'] === false
        && $query['post_status'] === ['publish'] && !in_array($withdrawn['post_status'], $query['post_status'], true),
        'Only public episodes qualify for series and Topic discovery after withdrawal');
}
echo "PASS VGN-87 offline episode authoring and withdrawal\n";
