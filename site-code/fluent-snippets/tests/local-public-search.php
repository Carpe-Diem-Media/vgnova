<?php
// Exercise the same search scope for direct URLs and Bricks filter requests.
function home_url() { return $GLOBALS['home']; }
function add_filter($name, $callback) { $GLOBALS['hooks'][$name] = $callback; }
function add_action($name, $callback) { add_filter($name, $callback); }
function get_post($id) { return $id === 3002 ? $GLOBALS['fixture'] : ($GLOBALS['people'][$id] ?? null); }
function check_search($ok, $reason) {
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}
class SearchQuery {
    public function __construct(public array $vars) {}
    public function get($name) { return $this->vars[$name] ?? null; }
    public function set($name, $value) { $this->vars[$name] = $value; }
}

$home = 'https://example.org';
$hooks = [];
require dirname(__DIR__) . '/vg-local-public-search.php';
check_search(!$hooks, 'Wrong site');
$home = 'http://localhost:10039';
require dirname(__DIR__) . '/vg-local-public-search.php';
$mark = $hooks['bricks/posts/query_vars'];
$apply = $hooks['pre_get_posts'];
$fixture = (object) ['post_type' => 'person', 'post_name' => 'vg-qa-4b-toetspersoon'];
$patch = json_decode(file_get_contents(dirname(__DIR__, 2) . '/discovery/search.json'), true, flags: JSON_THROW_ON_ERROR);
$allowed = $patch['settings']['vsloop']['query']['post_type'];
foreach ([$allowed, 'person', 'product', ['product', 'tc_templates'], 'tc_api_keys', 'page', []] as $requested) {
    $vars = ['post_type' => $requested, 'post_status' => 'private', 'has_password' => true, 'post__not_in' => [42]];
    $other = new SearchQuery($mark($vars, [], 'other'));
    $apply($other);
    check_search($other->vars === $vars, 'Unrelated loop changed');
    $q = new SearchQuery($mark($vars, $patch['settings']['vsloop'], 'vsloop'));
    $apply($q);
    $expected = array_values(array_intersect($allowed, (array) $requested));
    check_search($q->get('post_type') === ($expected ?: $allowed), 'Unexpected types');
    check_search($q->get('post__in') === ($expected ? null : [0]), 'Invalid type must return no rows');
    check_search($q->get('has_password') === false && $q->get('post_status') === 'publish', 'Visibility');
    check_search($q->get('post__not_in') === (in_array('person', $expected, true) ? [42, 3002] : [42]), 'Exclusions');
}
$baseline = ['query' => ['post_type' => array_slice($allowed, 0, 4)]];
$q = new SearchQuery($mark(['post_type' => 'product'], $baseline, 'vsloop'));
$apply($q);
check_search($q->get('post__in') === [0], 'Old page exposed products during rollout');
$title = 'Boek – deel 1 -uitsluit';
foreach (['vsloop' => 'Boek - deel 1 -uitsluit', 'other' => $title] as $loop => $expectedTitle) {
    $q = new SearchQuery($mark(['post_type' => 'product', 's' => $title], $patch['settings']['vsloop'], $loop));
    $apply($q);
    check_search($q->get('s') === $expectedTitle, 'Copied title or negative search term changed incorrectly');
}
$wpdb = new class {
    public string $posts = 'wp_posts';
    public function prepare($sql, $value) {
        return str_replace('%s', "'" . str_replace("'", "''", $value) . "'", $sql);
    }
};
$rank = $hooks['posts_orderby'];
$match = $hooks['posts_search'];
$order = 'wp_posts.post_date DESC, wp_posts.ID DESC';
$where = '(wp_posts.post_title LIKE %s) OR (wp_posts.post_content LIKE %s)';
$q = new SearchQuery($mark(['post_type' => 'post', 's' => 'Ma’s'], $patch['settings']['vsloop'], 'vsloop'));
$apply($q);
check_search($q->get('s') === "Ma's", 'Curly apostrophe');
foreach (['LIKE', 'NOT LIKE'] as $operator) {
    foreach (['post_title', 'post_excerpt', 'post_content'] as $column) {
        $predicate = "(wp_posts.$column $operator %s)";
        $expected = "(REPLACE(REPLACE(wp_posts.$column, '’', CHAR(39)), '‘', CHAR(39)) $operator %s)";
        check_search($match($predicate, $q) === $expected, "Apostrophe match for $column $operator");
    }
}
check_search($match("(wp_posts.post_password = '')", $q) === "(wp_posts.post_password = '')", 'Password predicate');
check_search(str_ends_with($rank($order, $q), " = 'Ma''s') DESC, " . $order), 'Exact match before existing order');
$q->set('brx_sort_applied', true);
check_search($rank($order, $q) === $order, 'Explicit sort must take priority');
foreach ([['s' => "Ma's"], ['vg_public_search' => ['post'], 's' => '']] as $vars) {
    $q = new SearchQuery($vars);
    check_search($rank($order, $q) === $order && $match($where, $q) === $where, 'Empty or unrelated search');
}
$fixture->post_name = 'real-profile';
$q = new SearchQuery($mark(['post_type' => 'person'], $patch['settings']['vsloop'], 'vsloop'));
$apply($q);
check_search(!$q->get('post__not_in'), 'Reused ID');

class SearchEvents {
    public function events_for_person($id) { return [31]; }
}
class SearchProducts {
    public function products_for_person($id) { return [41, 42]; }
}
class_alias(SearchEvents::class, 'Voelgoed\PlatformCore\Event\EventParticipationRepository');
class_alias(SearchProducts::class, 'Voelgoed\PlatformCore\Product\ProductContributionRepository');
function get_field($field, $id, $format) {
    check_search($id === 7 && !$format, 'Expected raw relationships for selected Person');
    return match ($field) {
        'person_articles_primary_author', 'person_articles_reviewed_by' => ['11'],
        'person_courses_expert' => ['21'],
        default => false,
    };
}
function get_posts($args) {
    check_search($args['post_status'] === 'publish' && !$args['has_password'], 'Private lookup');
    if ($args['post_type'] === 'person') return [$GLOBALS['people'][7], $GLOBALS['fixture']];
    check_search($args['post_type'] === 'uitsending', 'Unexpected post type');
    $meta = $args['meta_query'];
    check_search($meta['relation'] === 'OR' && $meta[0]['key'] === 'broadcast_hosts'
        && $meta[1]['key'] === 'broadcast_guests' && $meta[0]['value'] === '"7"'
        && $meta[1]['value'] === '"7"', 'Match whole serialized IDs for both roles');
    return [51];
}
function esc_html($text) { return htmlspecialchars($text); }
$people[7] = (object) ['ID' => 7, 'post_type' => 'person', 'post_title' => 'A & B',
    'post_status' => 'publish', 'post_password' => '', 'post_name' => 'a-b'];
$fixture = clone $people[7];
$fixture->ID = 3002;
$fixture->post_name = 'vg-qa-4b-toetspersoon';
$options = $hooks['bricks/filter_element/populated_options'];
$picker = (object) ['id' => 'vspick', 'settings' => ['filterQueryId' => 'vsloop']];
$choices = $options([], $picker);
check_search(array_column($choices, 'value') === ['', '7'] && $choices[1]['text'] === 'A &amp; B', 'Public options');
$picker->settings['filterQueryId'] = 'other';
check_search($options([], $picker) === [], 'Other selector changed');
$resolve = $hooks['bricks/query_filters/post_filter_query_vars'];
$scope = ['vg_public_search' => true];
check_search($resolve(['p' => 7], []) === ['p' => 7] && $resolve([], $scope) === [], 'Unrelated filters changed');
$results = $resolve(['p' => '7', 's' => 'woord'], $scope);
check_search($results === ['s' => 'woord', 'post__in' => [7, 11, 21, 51, 31, 41, 42]], 'Combined roles');
check_search($resolve(['p' => 7], $scope + ['post__in' => [21, 31], 'post__not_in' => [31]])['post__in'] === [21], 'Intersection');
check_search($resolve(['p' => 7, 'post__in' => [999]], $scope)['post__in'] === [0], 'Empty intersection');
foreach ([3002, '7x', -7, ['7'], 999, 0] as $invalid) {
    check_search($resolve(['p' => $invalid], $scope) === ['post__in' => [0]], 'Invalid or excluded ID');
}
foreach (['post_status' => 'draft', 'post_password' => 'protected', 'post_type' => 'post'] as $key => $value) {
    $people[8] = clone $people[7];
    $people[8]->$key = $value;
    check_search($resolve(['p' => 8], $scope)['post__in'] === [0], 'Unavailable profile');
}
echo "PASS LocalWP public search scope and contributor filters\n";
