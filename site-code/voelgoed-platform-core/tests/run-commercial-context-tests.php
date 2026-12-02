<?php
declare(strict_types=1);

define('ABSPATH', __DIR__);

function add_filter(string $hook, callable $callback, int $priority = 10, int $args = 1): void
{
    $GLOBALS['hooks'][$hook][] = $callback;
    $GLOBALS['hook_contracts'][$hook][] = [$callback, $priority, $args];
}

function add_action(string $hook, callable $callback, int $priority = 10, int $args = 1): void
{
    add_filter($hook, $callback, $priority, $args);
}

function remove_action(string $hook, callable|string $callback, int $priority = 10): bool
{
    return true;
}

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    foreach ($GLOBALS['hooks'][$hook] ?? [] as $callback) {
        $value = $callback($value, ...$args);
    }
    return $value;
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

function get_metadata_by_mid(string $type, int $id): object|false
{
    return $GLOBALS['meta_rows'][$id] ?? false;
}

final class WP_Post
{
    public function __construct(
        public int $ID,
        public string $post_type,
        public string $post_status = 'publish',
        public string $post_password = '',
        public string $post_title = '',
        public bool $viewable = true,
    ) {
    }
}

function is_singular(string $type): bool { return $GLOBALS['singular_type'] === $type; }
function get_queried_object(): mixed { return $GLOBALS['queried_article']; }
function is_preview(): bool { return $GLOBALS['preview']; }
function wp_doing_ajax(): bool { return $GLOBALS['ajax']; }
function wp_is_serving_rest_request(): bool { return $GLOBALS['reading_rest']; }
function bricks_is_builder_call(): bool { return $GLOBALS['builder']; }
function is_post_publicly_viewable(WP_Post $post): bool { return $post->viewable; }
function wp_strip_all_tags(string $text): string { return strip_tags($text); }
function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

final class WP_Error
{
    public function __construct(public string $code, public string $message, public array $data = [])
    {
    }
    public function get_error_code(): string { return $this->code; }
    public function get_error_message(): string { return $this->message; }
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
    public string $last_error = '';
    public array $lockAttempts = [];
    public array $referenceLookups = [];
    public ?string $blockedLock = null;

    public function prepare(string $sql, mixed ...$args): string
    {
        return vsprintf($sql, array_map(static fn ($value) => is_string($value) ? "'$value'" : $value, $args));
    }

    public function get_var(string $sql): ?int
    {
        if (str_starts_with($sql, 'SELECT GET_LOCK')) {
            $this->lockAttempts[] = $sql;
            return $this->lockAvailable && $sql !== $this->blockedLock ? 1 : 0;
        }
        if (str_starts_with($sql, 'SELECT RELEASE_LOCK')) {
            return 1;
        }
        $this->referenceLookups[] = $sql;
        if (!preg_match("/BINARY attribution.meta_value = '([0-9]+)'/", $sql, $match)) {
            throw new RuntimeException('Expected byte-exact reference SQL.');
        }
        foreach ($GLOBALS['meta'] as $article_id => $fields) {
            if (get_post($article_id)?->post_type === 'post' && in_array($match[1], $fields['article_vennoot'] ?? [], true)) {
                return $article_id;
            }
        }
        return null;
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

$GLOBALS['posts'][13] = $post(13, 'inherit', 'revision');
$GLOBALS['posts'][13]->post_parent = 11;
$GLOBALS['posts'][14] = $post(14, 'inherit', 'revision');
$GLOBALS['posts'][14]->post_parent = 44;
$GLOBALS['meta_rows'][101] = (object) ['post_id' => 13, 'meta_key' => 'article_vennoot', 'meta_value' => '44'];
$GLOBALS['meta_rows'][102] = (object) ['post_id' => 14, 'meta_key' => 'article_vennoot', 'meta_value' => '44'];

$locks_before_revision = $GLOBALS['wpdb']->lockAttempts;
same(null, apply_filters('add_post_metadata', null, 13, 'article_vennoot', ''), 'ACF can add an empty attribution snapshot to a native Article revision');
same(null, apply_filters('add_post_metadata', null, 13, 'article_vennoot', '44'), 'ACF can copy an attribution snapshot to a native Article revision');
same(null, apply_filters('update_post_metadata', null, 13, 'article_vennoot', '44'), 'ACF revision snapshot update does not change the canonical Article');
same(null, apply_filters('delete_post_metadata', null, 13, 'article_vennoot', '', false), 'native Article revision snapshot can be removed');
same(null, apply_filters('delete_post_metadata_by_mid', null, 101), 'WordPress can delete a native Article revision and its attribution snapshot');
same($locks_before_revision, $GLOBALS['wpdb']->lockAttempts, 'revision snapshot operations do not acquire Article or partner locks');
same([], get_post_meta(11, 'article_vennoot'), 'the revision is not canonical Article attribution');
rejects(fn () => apply_filters('add_post_metadata', null, 14, 'article_vennoot', '44'), 'non-Article revisions do not receive the exception');
rejects(fn () => apply_filters('delete_post_metadata_by_mid', null, 102), 'non-Article revision row deletion remains guarded');
rejects(fn () => apply_filters('delete_post_metadata', null, 13, 'article_vennoot', '', true), 'Article revision exception cannot authorize a bulk deletion');
$GLOBALS['posts'][11]->post_status = 'publish';
rejects(fn () => apply_filters('update_post_metadata', null, 11, 'article_vennoot', '44'), 'restoring a revision onto a public Article cannot change its attribution');
$GLOBALS['posts'][11]->post_status = 'draft';
rejects(fn () => apply_filters('update_post_metadata', null, 11, 'article_vennoot', '987654'), 'restoring an invalid partner onto a draft Article remains guarded');
same(null, apply_filters('update_post_metadata', null, 11, 'article_vennoot', '44'), 'restoring a valid partner to a withdrawn Article follows the canonical write path');
unset($GLOBALS['posts'][13], $GLOBALS['posts'][14], $GLOBALS['meta_rows']);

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
same('vg_commercial_future_policy', $model->can_publish_future(true, 11, get_post(11))->code, 'scheduled publication rechecks current eligibility');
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

$GLOBALS['posts'][44]->post_status = 'publish';
$partner_conversion = static fn () => $model->guard_post_data(['post_type' => 'page'], ['ID' => 44]);
foreach (['draft', 'future', 'publish', 'trash'] as $status) {
    $GLOBALS['posts'][11]->post_status = $status;
    rejects(fn () => $model->guard_permanent_delete(null, get_post(44)), "referenced Vennoot deletion blocked for $status Article");
    rejects($partner_conversion, "referenced Vennoot conversion blocked for $status Article");
}
rejects(fn () => $model->guard_post_data(['post_type' => 'post', 'post_status' => 'draft'], ['ID' => 44]), 'conversion to standard post also blocked');

$GLOBALS['posts'][11]->post_status = 'draft';
$model->release_locks();
$GLOBALS['wpdb']->lockAttempts = [];
same(null, $model->guard_meta_update(null, 11, 'article_vennoot', ''), 'unpublished authoritative edge can be cleared before fixture cleanup');
same(2, count($GLOBALS['wpdb']->lockAttempts), 'clearing acquires the Article and existing Vennoot locks');
$partner_lock = $GLOBALS['wpdb']->lockAttempts[1];
unset($GLOBALS['meta'][11]['article_vennoot']);
$GLOBALS['meta'][12]['article_vennoot'] = ['144'];
same(null, $model->guard_permanent_delete(null, get_post(44)), 'cleanup can delete after edges are cleared and ignores partial ID matches');
same(['post_type' => 'page'], $partner_conversion(), 'unreferenced Vennoot can be converted');
unset($GLOBALS['meta'][12]['article_vennoot']);

$model->release_locks();
$GLOBALS['wpdb']->lockAttempts = [];
same(null, $model->guard_meta_add(null, 11, 'article_vennoot', 44), 'valid draft attribution may be assigned');
same($partner_lock, $GLOBALS['wpdb']->lockAttempts[1], 'new edge uses the same endpoint lock as deletion');
rejects(fn () => $model->guard_meta_add(null, 11, 'article_vennoot', 99), 'a missing endpoint cannot be assigned after partner deletion');
$GLOBALS['posts'][11]->post_status = 'publish';
$GLOBALS['meta'][11]['article_vennoot'] = ['99'];
rejects(fn () => $save('publish'), 'already-published Leefstyl rejects an orphaned attribution on save');

$native_search = new class {
    public array $vars = [];
    public function is_main_query(): bool { return true; }
    public function is_search(): bool { return true; }
    public function set(string $key, mixed $value): void { $this->vars[$key] = $value; }
};
$model->scope_native_search($native_search);
same(false, $native_search->vars['cache_results'], 'native search bypasses cached discovery ID lists');
$mixed_types = ['post', 'mto-course', 'product', 'tc_events', 'person', 'vennoot'];
$rest_search = apply_filters('rest_post_search_query', ['post_type' => $mixed_types]);
same($mixed_types, $rest_search['post_type'], 'REST search preserves mixed native types');
$search_sql = $model->filter_commercial_where('base', $make_query($rest_search));
same(true, str_contains($search_sql, "wp_posts.post_type <> 'vennoot' OR"), 'mixed search eligibility does not filter other native types');
same(true, str_contains($search_sql, "wp_posts.post_status = 'publish'") && str_contains($search_sql, "BINARY partner_status.meta_value = 'active'"), 'native discovery uses published and explicit active eligibility');
same([], apply_filters('wp_sitemaps_posts_query_args', [], 'post'), 'ordinary sitemap remains unchanged');
same(false, apply_filters('wp_sitemaps_posts_query_args', [], 'vennoot')['cache_results'], 'Vennoot sitemap bypasses cached eligible IDs');
same(false, $collection['cache_results'], 'public REST collection bypasses cached eligible IDs');
foreach (['paused', 'expired', '', 'unexpected', 'active'] as $status) {
    $GLOBALS['meta'][44]['vennoot_status'] = $status === '' ? [] : [$status];
    same($status === 'active', $model->partner_is_public(44), "same-process visibility reflects status '$status'");
}

function check_and_publish_future_post(int $id): void
{
    $post = get_post($id);
    if ($post?->post_status === 'future') {
        $post->post_status = 'publish';
        $GLOBALS['native_publications'][] = $id;
    }
}

function wp_next_scheduled(string $hook, array $args): int|false
{
    return $GLOBALS['jobs'][$args[0]] ?? false;
}

function wp_schedule_single_event(int $time, string $hook, array $args): bool
{
    if ($hook !== 'publish_future_post' || count($args) !== 1 || isset($GLOBALS['jobs'][$args[0]])) {
        throw new RuntimeException('Retry must reuse the single native event identity.');
    }
    $GLOBALS['jobs'][$args[0]] = $time;
    if (!empty($GLOBALS['withdraw_while_scheduling'])) {
        $GLOBALS['posts'][$args[0]]->post_status = 'draft';
    }
    return true;
}

function wp_unschedule_event(int $time, string $hook, array $args): bool
{
    if ($hook !== 'publish_future_post' || ($GLOBALS['jobs'][$args[0]] ?? null) !== $time) {
        throw new RuntimeException('Expected unschedule of only the exact retry.');
    }
    unset($GLOBALS['jobs'][$args[0]]);
    return true;
}

require_once __DIR__ . '/../includes/Product/ProductContributionRepository.php';
require_once __DIR__ . '/../includes/Product/ProductContributionAdmin.php';
$admin = (new ReflectionClass(Voelgoed\PlatformCore\Product\ProductContributionAdmin::class))->newInstanceWithoutConstructor();
$admin->register();
$dispatch = $GLOBALS['hooks']['publish_future_post'][0];
$GLOBALS['native_publications'] = [];
$GLOBALS['jobs'] = [];
$GLOBALS['posts'][11]->post_date_gmt = gmdate('Y-m-d H:i:s', time() - 1);
$GLOBALS['posts'][44]->post_date_gmt = $GLOBALS['posts'][11]->post_date_gmt;
$GLOBALS['meta'][11]['article_vennoot'] = ['44'];
$GLOBALS['posts'][11]->post_status = 'future';
$GLOBALS['terms'][11] = [$term('leefstyl')];
$model->release_locks();
$GLOBALS['wpdb']->blockedLock = $partner_lock;
$dispatch(11);
same([], $GLOBALS['native_publications'], 'dispatcher does not publish before successful partner validation');
same([11], array_keys($GLOBALS['jobs']), 'partner contention leaves one native retry');
$dispatch(11);
same([11], array_keys($GLOBALS['jobs']), 'repeat contention preserves the existing job');
$GLOBALS['wpdb']->blockedLock = null;
unset($GLOBALS['jobs'][11]); // WP-Cron consumes the event before dispatching.
$dispatch(11);
same([11], $GLOBALS['native_publications'], 'recovered dispatcher invokes WordPress publication');

$model->release_locks();
$GLOBALS['posts'][11]->post_status = 'future';
$GLOBALS['terms'][11] = new WP_Error('database_read', 'Temporary taxonomy failure');
$dispatch(11);
same([11], array_keys($GLOBALS['jobs']), 'temporary term read failure queues a retry');
unset($GLOBALS['jobs'][11]);
$GLOBALS['terms'][11] = [];
$dispatch(11);
same([], $GLOBALS['jobs'], 'permanent missing classification never retries');
same('future', get_post(11)->post_status, 'permanent rejection leaves scheduled post unchanged');

$model->release_locks();
$GLOBALS['posts'][44]->post_status = 'future';
$GLOBALS['wpdb']->lockAvailable = false;
$dispatch(44);
same([44], array_keys($GLOBALS['jobs']), 'Vennoot contention uses the same native recovery path');
unset($GLOBALS['jobs'][44]);
$GLOBALS['posts'][44]->post_status = 'draft';
$dispatch(44);
same([], $GLOBALS['jobs'], 'withdrawn posts do not retry');
$GLOBALS['posts'][44]->post_status = 'future';
$GLOBALS['withdraw_while_scheduling'] = true;
$dispatch(44);
same([], $GLOBALS['jobs'], 'withdrawal racing a retry clears only that retry');
$GLOBALS['withdraw_while_scheduling'] = false;
$GLOBALS['posts'][44]->post_status = 'future';
$GLOBALS['posts'][44]->post_date_gmt = gmdate('Y-m-d H:i:s', time() - 700);
$dispatch(44);
same([], $GLOBALS['jobs'], 'transient retries stop beyond the bounded recovery window');
same([11], $GLOBALS['native_publications'], 'invalid, withdrawn and expired-window jobs never publish');
$GLOBALS['wpdb']->lockAvailable = true;

$model->release_locks();

$token = '{vg_article_historical_vennoot_credit}';
$tag_hook = 'bricks/dynamic_data/render_tag';
$content_hook = 'bricks/dynamic_data/render_content';
foreach ([
    'bricks/dynamic_tags_list' => ['register_historical_credit_tag', 1],
    $tag_hook => ['render_historical_credit_tag', 3],
    $content_hook => ['render_historical_credit_content', 3],
    'bricks/frontend/render_data' => ['render_historical_credit_content', 2],
] as $hook => [$method, $args]) {
    same([[[$model, $method], 10, $args]], $GLOBALS['hook_contracts'][$hook], "$hook contract");
}
$registered = apply_filters('bricks/dynamic_tags_list', [['name' => '{existing}']]);
same(['{existing}', $token], array_column($registered, 'name'), 'historical token registration preserves other tags');

$article = new WP_Post(701, 'post');
$partner = new WP_Post(702, 'vennoot', post_title: '<b>Vennoot</b> & Seuns');
$GLOBALS['posts'][702] = $partner;
$GLOBALS['queried_article'] = $article;
$GLOBALS['singular_type'] = 'post';
foreach (['preview', 'ajax', 'reading_rest', 'builder'] as $flag) {
    $GLOBALS[$flag] = false;
}
$leefstyl = (object) ['taxonomy' => CommercialContext::TAXONOMY, 'slug' => 'leefstyl'];
$GLOBALS['terms'][701] = [$leefstyl];
$GLOBALS['meta'][701][CommercialContext::PARTNER_META] = ['702'];
$GLOBALS['meta'][702]['vennoot_status'] = ['paused'];
$expected = 'Oorspronklik in samewerking met Vennoot &amp; Seuns gepubliseer.';
$credit = static fn () => apply_filters($tag_hook, $token, $article, 'text');
same($expected, $credit(), 'paused publication renders safe plain historical credit');
same($expected, apply_filters($tag_hook, trim($token, '{}'), $article, 'text'), 'unbraced tag');
same('', apply_filters($tag_hook, $token, $article, 'link'), 'only text context supported');
same($token . '_other', apply_filters($tag_hook, $token . '_other', $article), 'unrelated tag preserved');
same('<p>{post_title} ' . $expected . '</p>', apply_filters($content_hook, '<p>{post_title} ' . $token . '</p>', $article), 'exact token replacement');
same('{post_title}', apply_filters($content_hook, '{post_title}', $article), 'unrelated content preserved');
same($expected, apply_filters('bricks/frontend/render_data', $token, $article), 'frontend data callback');
same('', apply_filters($tag_hook, $token, new WP_Post(703, 'post')), 'incidental Article loop suppressed');
same('', apply_filters($tag_hook, $token, $partner), 'related object passed as rendering context suppressed');

$probe = static function (&$value, mixed $replacement, string $reason) use ($credit): void {
    $prior = $value;
    try {
        $value = $replacement;
        same('', $credit(), $reason);
    } finally {
        $value = $prior;
    }
};
foreach (['preview', 'ajax', 'reading_rest', 'builder'] as $flag) {
    $probe($GLOBALS[$flag], true, "unsupported $flag context");
}
$probe($GLOBALS['queried_article'], null, 'missing queried object');
$probe($GLOBALS['singular_type'], 'archive', 'archive cannot use incidental Article');
foreach (['draft', 'private', 'trash'] as $status) {
    $probe($article->post_status, $status, "$status Article excluded");
    $probe($partner->post_status, $status, "$status partner excluded");
}
$probe($article->post_type, 'page', 'wrong Article type excluded');
$probe($article->post_password, 'private', 'password protected Article excluded');
$probe($partner->post_password, 'private', 'password protected partner excluded');
$probe($article->viewable, false, 'non-viewable Article excluded');
$probe($partner->viewable, false, 'non-viewable partner excluded');
$probe($GLOBALS['posts'][702], null, 'missing partner excluded');
$probe($partner->post_type, 'person', 'wrong partner type excluded');
$probe($partner->post_title, '<b> </b>', 'empty partner name excluded');
foreach ([[], [$leefstyl, $leefstyl], [(object) ['slug' => 'leefstyl']], [(object) ['taxonomy' => CommercialContext::TAXONOMY, 'slug' => 'editorial']], new WP_Error('read', 'term read failed')] as $i => $test_terms) {
    $probe($GLOBALS['terms'][701], $test_terms, "invalid classification case $i");
}
foreach ([[], ['702', '702'], [['702']], ['0702'], ['-1'], ['999']] as $i => $test_ids) {
    $probe($GLOBALS['meta'][701][CommercialContext::PARTNER_META], $test_ids, "invalid attribution case $i");
}
foreach ([[], ['invalid'], ['paused', 'paused'], ['active']] as $i => $test_statuses) {
    $probe($GLOBALS['meta'][702]['vennoot_status'], $test_statuses, "ineligible partnership case $i");
}
$probe($GLOBALS['wpdb']->last_error, 'could not read', 'database read failure suppresses output');
$GLOBALS['meta'][702]['vennoot_status'] = ['expired'];
same($expected, $credit(), 'expired partnership renders historical credit');
$probe($partner->post_status, 'private', 'identity withdrawal suppresses historical credit');
same($expected, $credit(), 'restored published identity remains expired and earns historical credit');
$GLOBALS['meta'][702]['vennoot_status'] = ['active'];
same('', $credit(), 'commercial reactivation suppresses historical credit');

echo "Commercial context tests passed.\n";
