<?php
declare(strict_types=1);

define('ABSPATH', __DIR__);

function add_filter(string $hook, callable $callback, int $priority = 10, int $args = 1): void
{
    $GLOBALS['hooks'][$hook][] = $callback;
}

function add_action(string $hook, callable $callback, int $priority = 10, int $args = 1): void
{
    add_filter($hook, $callback, $priority, $args);
}

function get_post(int $id): ?object
{
    return $GLOBALS['posts'][$id] ?? null;
}

function wp_get_object_terms(int $id, string $taxonomy): array|WP_Error
{
    return $GLOBALS['terms'][$id] ?? [];
}

function is_wp_error(mixed $value): bool
{
    return $value instanceof WP_Error;
}

function get_post_meta(int $id, string $key, bool $single = false): mixed
{
    $values = $GLOBALS['meta'][$id][$key] ?? [];
    return $single ? ($values[0] ?? '') : $values;
}

final class WP_Error
{
    public function __construct(public string $code, public string $message, public array $data = [])
    {
    }
}

function wp_die(string $message, string $title, array $args): never
{
    throw new DomainException($message, $args['response']);
}

function clean_post_cache(int $id): void
{
}

function wp_cache_delete(int $id, string $group): void
{
}

function wp_get_post_parent_id(int $id): int
{
    return 0;
}

function get_current_blog_id(): int
{
    return 1;
}

function same(mixed $expected, mixed $actual, string $scenario): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($scenario . ': ' . var_export([$expected, $actual], true));
    }
    echo "PASS $scenario\n";
}

function rejects(callable $operation, string $scenario): void
{
    try {
        $operation();
    } catch (DomainException $error) {
        same(409, $error->getCode(), $scenario);
        return;
    }
    throw new RuntimeException("Expected rejection: $scenario");
}

require_once __DIR__ . '/../includes/Taxonomy/CommercialContext.php';

use Voelgoed\PlatformCore\Taxonomy\CommercialContext;

$GLOBALS['wpdb'] = new class {
    public string $posts = 'wp_posts';
    public string $term_relationships = 'wp_term_relationships';
    public string $term_taxonomy = 'wp_term_taxonomy';
    public string $terms = 'wp_terms';
    public string $postmeta = 'wp_postmeta';
    public bool $lockAvailable = true;

    public function prepare(string $sql, mixed ...$args): string
    {
        return vsprintf($sql, array_map(static fn ($value) => is_string($value) ? "'$value'" : $value, $args));
    }

    public function get_var(string $sql): int
    {
        return $this->lockAvailable ? 1 : 0;
    }
};

$model = new CommercialContext();
$model->register();
same(true, isset($GLOBALS['hooks']['voelgoed/platform_core/future_post_can_publish']), 'existing scheduler guard registered');

$post = static fn (int $id, string $status, string $type = 'post'): object =>
    (object) ['ID' => $id, 'post_type' => $type, 'post_status' => $status, 'post_password' => ''];
$term = static fn (string $slug, string $taxonomy = 'commercial_context', int $id = 1): object =>
    (object) ['slug' => $slug, 'taxonomy' => $taxonomy, 'term_id' => $id];

$GLOBALS['posts'] = [11 => $post(11, 'draft'), 12 => $post(12, 'publish'), 44 => $post(44, 'publish', 'vennoot')];
$GLOBALS['meta'] = [44 => ['vennoot_status' => ['active']]];
$GLOBALS['terms'] = [];
$save = static fn (string $status, int $id = 11, array $input = []): array =>
    $model->guard_post_data(['post_type' => 'post', 'post_status' => $status], ['ID' => $id] + $input);

same('draft', $save('draft')['post_status'], 'unclassified draft allowed');
rejects(fn () => $save('publish'), 'missing first publication rejected');
rejects(fn () => $save('future'), 'missing scheduled publication rejected before status write');
rejects(fn () => $save('publish', 0), 'one-step public insert rejected');
same('publish', $save('publish', 12)['post_status'], 'historical live blank can be edited');
same('draft', $save('draft', 12)['post_status'], 'historical withdrawal allowed');
$GLOBALS['posts'][12]->post_status = 'draft';
rejects(fn () => $save('publish', 12), 'historical republication requires classification');

foreach (['editorial', 'promosie', 'eie-promosie'] as $slug) {
    $GLOBALS['terms'][11] = [$term($slug)];
    same('publish', $save('publish')['post_status'], "$slug independent publication");
}
foreach ([
    'multiple' => [$term('editorial'), $term('promosie')],
    'unknown' => [$term('unknown')],
    'foreign' => [$term('editorial', 'content_topic')],
] as $label => $assigned_terms) {
    $GLOBALS['terms'][11] = $assigned_terms;
    rejects(fn () => $save('publish'), "$label classification rejected");
}

$GLOBALS['terms'][11] = [$term('leefstyl')];
rejects(fn () => $save('publish'), 'Leefstyl requires stored attribution');
$GLOBALS['meta'][11]['article_vennoot'] = ['12'];
rejects(fn () => $save('publish'), 'wrong partner post type rejected');
$GLOBALS['meta'][11]['article_vennoot'] = ['44'];

foreach (['paused', 'expired', '', 'unknown'] as $status) {
    $GLOBALS['meta'][44]['vennoot_status'] = [$status];
    same(false, $model->partner_is_public(44), "partner fails closed for status '$status'");
    rejects(fn () => $save('publish'), "new Leefstyl rejects status '$status'");
}
$GLOBALS['meta'][44]['vennoot_status'] = ['active'];
foreach (['private', 'draft'] as $status) {
    $GLOBALS['posts'][44]->post_status = $status;
    same(false, $model->partner_is_public(44), "active $status partner excluded");
}
$GLOBALS['posts'][44]->post_status = 'publish';
same(false, $model->partner_is_public(99), 'missing partner excluded');
same(true, $model->partner_is_public(44), 'published active partner qualifies');
same('publish', $save('publish')['post_status'], 'qualified Leefstyl publication');
same('future', $save('future')['post_status'], 'qualified scheduling');

$GLOBALS['posts'][11]->post_status = 'future';
same(true, $model->can_publish_future(true, 11, get_post(11)), 'scheduled publication validates stored facts');
$GLOBALS['meta'][44]['vennoot_status'] = ['expired'];
same(false, $model->can_publish_future(true, 11, get_post(11)), 'scheduled publication rechecks current eligibility');
$GLOBALS['meta'][44]['vennoot_status'] = ['active'];
same(true, $model->can_publish_future(true, 11, get_post(11)), 'scheduled publication can be retried after correction');

$GLOBALS['posts'][11]->post_status = 'publish';
$GLOBALS['meta'][44]['vennoot_status'] = ['expired'];
same('publish', $save('publish')['post_status'], 'expired partner does not invalidate historic publication');
same(['44'], get_post_meta(11, 'article_vennoot'), 'durable attribution is retained');
rejects(fn () => $save('publish', 11, ['tax_input' => ['commercial_context' => [2]]]), 'combined taxonomy change rejected before saving');
rejects(fn () => $save('publish', 11, ['meta_input' => ['article_vennoot' => 45]]), 'combined attribution change rejected before saving');
rejects(fn () => $model->guard_term_write(11, 2, 'commercial_context'), 'direct term add rejected');
rejects(fn () => $model->guard_term_write(11, [1], 'commercial_context'), 'direct term delete rejected');
rejects(fn () => $model->guard_meta_update(null, 11, 'article_vennoot', 45), 'direct partner replacement rejected');
same(null, $model->guard_meta_update(null, 11, 'article_vennoot', 44), 'unchanged ACF attribution allowed');
rejects(fn () => $model->guard_meta_delete(null, 11, 'article_vennoot', '', false), 'direct partner removal rejected');

$make_query = static fn (array $vars) => new class ($vars) {
    public function __construct(public array $vars) {}
    public function get(string $key): mixed { return $this->vars[$key] ?? ''; }
};
same('base', $model->filter_commercial_where('base', $make_query([])), 'unmarked query untouched');
$editorial = $model->filter_commercial_where('base', $make_query(['vg_commercial_context' => 'editorial']));
same(true, str_contains($editorial, "term.slug = 'editorial'") && str_contains($editorial, 'HAVING COUNT(*) = 1'), 'editorial positively requires one canonical term');
$GLOBALS['meta'][44]['vennoot_status'] = ['active'];
$related = $model->filter_commercial_where('base', $make_query(['vg_commercial_context' => 'leefstyl', 'vg_article_vennoot' => 44]));
same(true, str_contains($related, "term.slug = 'leefstyl'") && str_contains($related, "BINARY attribution.meta_value = '44'") && str_contains($related, "post_status = 'publish'"), 'partner query uses exact ID and published posts');
same('base AND 1=0', $model->filter_commercial_where('base', $make_query(['vg_commercial_context' => 'unknown'])), 'unknown query context fails closed');

$model->release_locks();
$GLOBALS['wpdb']->lockAvailable = false;
try {
    $save('publish');
    throw new RuntimeException('Expected failed lock to abort');
} catch (DomainException $error) {
    same(503, $error->getCode(), 'lock failure rejects before write');
}
$GLOBALS['wpdb']->lockAvailable = true;
same('publish', $save('publish')['post_status'], 'retry after lock recovery');
$model->release_locks();


function is_admin(): bool
{
    return false;
}

function current_user_can(string $capability, int $id = 0): bool
{
    return false;
}

function get_the_ID(): int
{
    return 11;
}

function get_post_type(int $id): string|false
{
    return get_post($id)->post_type ?? false;
}

function get_queried_object_id(): int
{
    return 44;
}

function wp_unslash(array $input): array
{
    return $input;
}

$request = static fn (array $input) => new class ($input) {
    public function __construct(private array $input) {}
    public function get_param(string $key): mixed { return $this->input[$key] ?? null; }
    public function has_param(string $key): bool { return array_key_exists($key, $this->input); }
};
$GLOBALS['posts'][11]->post_status = 'draft';
$GLOBALS['terms'][11] = [$term('editorial')];
$prepared = (object) ['ID' => 11, 'post_status' => 'publish'];
same($prepared, $model->guard_rest_post($prepared, $request([])), 'REST publishes saved draft facts');
same('vg_commercial_publication', $model->guard_rest_post($prepared, $request([
    'acf' => ['commercial_context' => 25],
]))->code, 'REST rejects classification supplied in same publication request');
$_POST = ['acf' => ['field_vg_commercial_context' => '25']];
rejects(fn () => $save('publish'), 'classic editor rejects conflicting post-save ACF payload');
$_POST = ['acf' => ['field_vg_commercial_context' => '1']];
same('publish', $save('publish')['post_status'], 'unchanged classic ACF payload permits publication');
$_POST = [];

same([], $model->commercial_bricks_query([], ['_cssClasses' => 'vg-vennoot-articles-query-other']), 'unmarked and partial Bricks markers unchanged');
$vars = $model->commercial_bricks_query([], ['_cssClasses' => ['vg-vennoot-articles-query']]);
same(44, $vars['vg_article_vennoot'], 'Bricks reverse query binds the exact queried partner');
same(false, $vars['suppress_filters'], 'Bricks reverse query enables the commercial SQL predicate');
same('editorial', $model->commercial_bricks_query([], ['_cssClasses' => 'x vg-commercial-editorial-query'])['vg_commercial_context'], 'marked editorial Bricks query opts into positive classification');

$single_query = new class {
    public int $post_count = 1;
    public int $found_posts = 1;
    public function is_main_query(): bool { return true; }
    public function is_singular(): bool { return true; }
    public function is_preview(): bool { return false; }
};
$GLOBALS['terms'][11] = [$term('leefstyl')];
$element = (object) ['settings' => ['_cssClasses' => 'vg-article-active-vennoot-link']];
same(true, $model->show_active_partner_link(true, $element), 'active explicit Leefstyl link can render');
same([get_post(44)], $model->hide_ineligible_partner_single([get_post(44)], $single_query), 'active partner remains in the singular query');
$GLOBALS['meta'][44]['vennoot_status'] = ['paused'];
same(false, $model->show_active_partner_link(true, $element), 'paused partner link hidden without erasing attribution');
same([], $model->hide_ineligible_partner_single([get_post(44)], $single_query), 'inactive direct singular request has no post to render');
same(0, $single_query->post_count, 'inactive singular result count cleared');
same(0, $model->commercial_bricks_query([], ['_cssClasses' => 'vg-vennoot-articles-query'])['vg_article_vennoot'], 'inactive reverse loop binds a fail-closed ID');

$GLOBALS['posts'][11]->post_status = 'publish';
rejects(fn () => $model->guard_permanent_delete(null, get_post(11)), 'published Article cannot be hard-deleted before withdrawal');
$GLOBALS['posts'][11]->post_status = 'draft';
same(null, $model->guard_permanent_delete(null, get_post(11)), 'withdrawn Article can pass the publication guard for authorised deletion');
same('Leefstyl', $model->guard_term_insert('Leefstyl', 'commercial_context', ['slug' => 'leefstyl']), 'governed exact-label term insert allowed');
same('vg_commercial_vocabulary', $model->guard_term_insert('Wrong', 'commercial_context', ['slug' => 'leefstyl'])->code, 'unapproved label rejected');
same('vg_commercial_vocabulary', $model->guard_term_insert('Extra', 'commercial_context', ['slug' => 'extra'])->code, 'unapproved slug rejected');
rejects(fn () => $model->guard_term_delete(1, 'commercial_context'), 'commercial vocabulary deletion requires separate migration');
same(
    'base AND 1=0',
    $model->filter_commercial_where('base', $make_query(['vg_commercial_context' => ['editorial']])),
    'malformed query selector fails closed'
);
same(true, str_ends_with($model->filter_commercial_where('base', $make_query([
    'vg_commercial_context' => 'leefstyl', 'vg_article_vennoot' => '44abc',
])), ' AND 1=0'), 'malformed partner ID fails closed');

function get_post_type_object(string $type): object
{
    return (object) [
        'show_in_rest' => true, 'rest_namespace' => 'wp/v2', 'rest_base' => 'vennoot',
        'cap' => (object) ['edit_posts' => 'edit_posts'],
    ];
}

$partner_request = new class {
    public function get_method(): string { return 'GET'; }
    public function get_route(): string { return '/wp/v2/vennoot/44'; }
    public function get_param(string $key): mixed { return null; }
};
same('rest_post_invalid_id', $model->guard_partner_rest_single(null, [], $partner_request)->code, 'inactive public Vennoot REST single returns not found');
$GLOBALS['meta'][44]['vennoot_status'] = ['active'];
same(null, $model->guard_partner_rest_single(null, [], $partner_request), 'active Vennoot REST single reaches core permission checks');
$collection = $model->scope_partner_rest_collection([], $partner_request);
same(true, $collection['vg_public_vennote'], 'public Vennoot REST collection opts into eligibility');
same(true, str_contains($model->filter_commercial_where('', $make_query($collection)), "BINARY partner_status.meta_value = 'active'"), 'REST SQL requires an explicit active status');

$model->release_locks();

echo "Commercial context tests passed.\n";
