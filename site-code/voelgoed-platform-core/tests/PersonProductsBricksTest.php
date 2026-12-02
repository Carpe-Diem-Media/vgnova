<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Product\ProductContributionRepository;
use Voelgoed\PlatformCore\Product\ProductRoleVocabulary;
use Voelgoed\PlatformCore\Product\PersonProductsBricks;

if (! class_exists('VGPC_TestPersonProductsBricksDatabase', false)) {
    class VGPC_TestPersonProductsBricksDatabase
    {
        public static array $page_data = [];
    }
}

if (! class_exists('Bricks\\Database')) {
    class_alias(VGPC_TestPersonProductsBricksDatabase::class, 'Bricks\\Database');
}

if (! function_exists('is_singular')) {
    function is_singular(string $type = ''): bool
    {
        return (bool) ($GLOBALS['vgpc_person_products_test_is_singular'] ?? false);
    }
}

if (! function_exists('get_queried_object')) {
    function get_queried_object(): mixed
    {
        return $GLOBALS['vgpc_person_products_test_queried_object'] ?? null;
    }
}

if (! function_exists('get_the_ID')) {
    function get_the_ID(): int|false
    {
        $post_id = $GLOBALS['vgpc_person_products_test_the_id'] ?? 0;
        return is_int($post_id) && $post_id > 0 ? $post_id : false;
    }
}

if (! function_exists('bricks_is_builder')) {
    function bricks_is_builder(): bool
    {
        return (bool) ($GLOBALS['vgpc_person_products_test_bricks_builder'] ?? false);
    }
}

if (! function_exists('bricks_is_builder_call')) {
    function bricks_is_builder_call(): bool
    {
        return (bool) ($GLOBALS['vgpc_person_products_test_bricks_builder_call'] ?? false);
    }
}

final class WP_Post
{
    public string $post_password = '';
    public bool $viewable = true;

    public function __construct(public int $ID, public string $post_type, public string $post_status) {}
}

function is_post_publicly_viewable(WP_Post $post): bool
{
    return $post->viewable;
}

class WC_Product
{
    public function __construct(private int $id, private string $catalog, private bool $visible) {}
    public function get_id(): int { return $this->id; }
    public function get_catalog_visibility(): string { return $this->catalog; }
    public function is_visible(): bool { return $this->visible; }
}

function wc_get_product(int $id): WC_Product|false
{
    $GLOBALS['vgpc_test_product_model_reads'][] = $id;
    $state = $GLOBALS['vgpc_test_product_visibility'][$id] ?? ['visible', true];
    if ($state === 'error') {
        throw new RuntimeException('Provider read error');
    }

    return $state === 'missing' ? false : new WC_Product($id, ...$state);
}

final class PersonProductsBricksTest
{
    private const PERSON_ONE = 201;
    private const PERSON_TWO = 202;
    private const PRODUCT_ONE = 501;
    private const PRODUCT_TWO = 502;
    private const PRODUCT_THREE = 503;
    private const EVENT = 301;
    private const NON_PERSON_POST = 401;
    private const CONTRIBUTION_BASE = 701;

    public function test_bricks_preview_person_is_accepted(): void
    {
        $this->fixture();
        $GLOBALS['vgpc_person_products_test_bricks_builder_call'] = true;
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_TWO, self::PRODUCT_ONE]);
        VGPC_TestPersonProductsBricksDatabase::$page_data = ['preview_or_post_id' => self::PERSON_ONE];
        $GLOBALS['vgpc_person_products_test_is_singular'] = true;
        $GLOBALS['vgpc_person_products_test_queried_object'] = get_post(self::PERSON_TWO);

        vgpc_test_same(
            $this->canonical_query([self::PRODUCT_ONE, self::PRODUCT_TWO]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'Bricks preview Person must be accepted before lower-priority contexts.'
        );
    }

    public function test_bricks_preview_non_person_fails_closed(): void
    {
        $this->fixture();
        $GLOBALS['vgpc_person_products_test_bricks_builder_call'] = true;
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        VGPC_TestPersonProductsBricksDatabase::$page_data = ['preview_or_post_id' => self::PRODUCT_ONE];
        $GLOBALS['vgpc_person_products_test_is_singular'] = true;
        $GLOBALS['vgpc_person_products_test_queried_object'] = get_post(self::PERSON_ONE);

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A non-Person Bricks preview must fail closed.'
        );
    }

    public function test_non_person_preview_blocks_stale_global_person(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        VGPC_TestPersonProductsBricksDatabase::$page_data = ['preview_or_post_id' => self::PRODUCT_ONE];
        $GLOBALS['post'] = get_post(self::PERSON_ONE);

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A Product preview must block a stale lower-priority global Person.'
        );
    }

    public function test_singular_queried_person_is_accepted_without_preview(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $GLOBALS['vgpc_person_products_test_is_singular'] = true;
        $GLOBALS['vgpc_person_products_test_queried_object'] = get_post(self::PERSON_ONE);
        $GLOBALS['vgpc_person_products_test_the_id'] = self::PERSON_TWO;

        vgpc_test_same(
            $this->canonical_query([self::PRODUCT_ONE]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'The queried singular Person must be accepted when Bricks has no preview ID.'
        );
    }

    public function test_singular_queried_non_person_fails_closed(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $GLOBALS['vgpc_person_products_test_is_singular'] = true;
        $GLOBALS['vgpc_person_products_test_queried_object'] = get_post(self::PRODUCT_ONE);
        $GLOBALS['vgpc_person_products_test_the_id'] = self::PERSON_ONE;

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A singular Product must fail closed instead of using a lower-priority Person.'
        );
    }

    public function test_singular_non_person_blocks_get_the_id_and_global_person_fallbacks(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $this->add_post(self::NON_PERSON_POST, 'post');
        $GLOBALS['vgpc_person_products_test_is_singular'] = true;
        $GLOBALS['vgpc_person_products_test_queried_object'] = get_post(self::NON_PERSON_POST);
        $GLOBALS['vgpc_person_products_test_the_id'] = self::PERSON_ONE;
        $GLOBALS['post'] = get_post(self::PERSON_ONE);

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A singular non-Person must stop resolution before get_the_ID or global $post.'
        );
    }

    public function test_get_the_id_person_fallback_is_rejected(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $GLOBALS['vgpc_person_products_test_the_id'] = self::PERSON_ONE;

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A loop Person cannot establish an outer context.'
        );
    }

    public function test_get_the_id_non_person_fails_closed_before_global_person(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $GLOBALS['vgpc_person_products_test_the_id'] = self::PRODUCT_ONE;
        $GLOBALS['post'] = get_post(self::PERSON_ONE);

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A get_the_ID Product must block a lower-priority global Person.'
        );
    }

    public function test_global_person_fallback_is_rejected(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_TWO, [self::PRODUCT_TWO]);
        $GLOBALS['post'] = get_post(self::PERSON_TWO);

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A global Person cannot establish an outer context.'
        );
    }

    public function test_global_non_person_fails_closed(): void
    {
        $this->fixture();
        $GLOBALS['post'] = get_post(self::PRODUCT_ONE);

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A global non-Person post must fail closed.'
        );
    }

    public function test_unresolved_explicit_preview_blocks_lower_person_context(): void
    {
        $this->fixture();
        $GLOBALS['vgpc_person_products_test_bricks_builder_call'] = true;
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        VGPC_TestPersonProductsBricksDatabase::$page_data = ['preview_or_post_id' => 9999];
        $GLOBALS['vgpc_person_products_test_the_id'] = self::PERSON_ONE;

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A positive preview ID that does not resolve to a Person must block lower-priority fallback.'
        );
    }

    public function test_invalid_person_context_does_not_start_repository_product_queries(): void
    {
        $this->fixture();
        $this->set_outer(self::PRODUCT_ONE);
        $query_calls = [];
        $GLOBALS['vgpc_test_get_posts_handler'] = static function (array $args) use (&$query_calls): array {
            $query_calls[] = $args;
            return [];
        };

        vgpc_test_same(
            $this->canonical_query([0]),
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block'),
            'A non-Person context must produce the guaranteed-empty query.'
        );
        vgpc_test_same([], $query_calls, 'Invalid context must be rejected before the repository performs relationship queries.');
    }

    public function test_exact_query_marker_is_recognized_as_a_css_token(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $this->set_outer(self::PERSON_ONE);

        vgpc_test_same(
            $this->canonical_query([self::PRODUCT_ONE]),
            $this->adapter()->filter_product_query_vars([], ['_cssClasses' => 'grid vg-person-products-query card'], 'loop', 'block'),
            'The exact query marker must trigger the canonical Product query.'
        );
    }

    public function test_similar_query_tokens_do_not_trigger_behavior(): void
    {
        $this->fixture();
        $query_vars = ['post_type' => 'post', 'meta_query' => [['key' => 'preserve']]];
        foreach ([
            'vg-person-products-query-extra',
            'prefix-vg-person-products-query',
            'vg-person-products-query-suffix',
            ['vg-person-products-query-extra'],
        ] as $classes) {
            vgpc_test_same(
                $query_vars,
                $this->adapter()->filter_product_query_vars($query_vars, ['_cssClasses' => $classes], 'loop', 'block'),
                'A partial or similar class name must not trigger the Product query adapter.'
            );
        }
    }

    public function test_unmarked_query_remains_unchanged(): void
    {
        $this->fixture();
        $query_vars = ['post_type' => 'medewerker', 'post_status' => 'private', 'posts_per_page' => 4];

        vgpc_test_same(
            $query_vars,
            $this->adapter()->filter_product_query_vars($query_vars, ['_cssClasses' => 'ordinary-card'], 'loop', 'block'),
            'An unmarked Bricks query must remain unchanged.'
        );
    }

    public function test_query_uses_repository_product_order_deterministically(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_THREE, self::PRODUCT_ONE, self::PRODUCT_TWO]);
        $this->set_outer(self::PERSON_ONE);

        vgpc_test_same(
            [self::PRODUCT_ONE, self::PRODUCT_TWO, self::PRODUCT_THREE],
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block')['post__in'] ?? null,
            'The adapter must preserve the repository Product ID order.'
        );
    }

    public function test_marked_query_is_constrained_to_published_products(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $this->set_outer(self::PERSON_ONE);
        $query = $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block');

        vgpc_test_same('product', $query['post_type'] ?? null, 'The marked query must target WooCommerce Products.');
        vgpc_test_same('publish', $query['post_status'] ?? null, 'The marked query must return published Products only.');
        vgpc_test_same('post__in', $query['orderby'] ?? null, 'The marked query must preserve repository ordering.');
    }

    public function test_empty_repository_result_uses_post_in_zero(): void
    {
        $this->fixture();
        $this->set_outer(self::PERSON_ONE);

        vgpc_test_same(
            [0],
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block')['post__in'] ?? null,
            'An empty reverse repository result must never broaden to all Products.'
        );
    }

    public function test_exact_section_marker_hides_empty_frontend_section(): void
    {
        $this->fixture();
        $this->set_outer(self::PERSON_ONE);

        vgpc_test_same(
            false,
            $this->adapter()->filter_products_section_render(true, $this->section('layout vg-person-products-section card')),
            'The exact marked frontend section must hide when the repository returns no Products.'
        );
    }

    public function test_section_marker_array_token_is_recognized(): void
    {
        $this->fixture();
        $this->set_outer(self::PERSON_ONE);

        vgpc_test_same(
            false,
            $this->adapter()->filter_products_section_render(true, $this->section(['vg-person-products-section'])),
            'An exact section class token in Bricks array settings must be recognized.'
        );
    }

    public function test_similar_section_tokens_do_not_trigger_behavior(): void
    {
        $this->fixture();
        $this->set_outer(self::PERSON_ONE);

        foreach ([
            'vg-person-products-section-extra',
            'prefix-vg-person-products-section',
            'vg-person-products-section-suffix',
            ['vg-person-products-section-extra'],
        ] as $classes) {
            vgpc_test_same(
                true,
                $this->adapter()->filter_products_section_render(true, $this->section($classes)),
                'A similar or partial section token must not hide an unmarked section.'
            );
        }
    }

    public function test_unmarked_section_preserves_the_incoming_render_decision(): void
    {
        $this->fixture();

        vgpc_test_same(
            false,
            $this->adapter()->filter_products_section_render(false, $this->section('ordinary-section')),
            'An unmarked section must preserve an incoming false render decision.'
        );
        vgpc_test_same(
            true,
            $this->adapter()->filter_products_section_render(true, $this->section('ordinary-section')),
            'An unmarked section must preserve an incoming true render decision.'
        );
    }

    public function test_empty_section_remains_visible_in_bricks_builder(): void
    {
        $this->fixture();
        $GLOBALS['vgpc_person_products_test_bricks_builder'] = true;

        vgpc_test_same(
            true,
            $this->adapter()->filter_products_section_render(true, $this->section('vg-person-products-section')),
            'The builder context must keep an empty Product section editable.'
        );
    }

    public function test_empty_section_remains_visible_during_bricks_builder_calls(): void
    {
        $this->fixture();
        $GLOBALS['vgpc_person_products_test_bricks_builder_call'] = true;

        vgpc_test_same(
            true,
            $this->adapter()->filter_products_section_render(true, $this->section('vg-person-products-section')),
            'AJAX/REST builder calls must keep an empty Product section editable.'
        );
    }

    public function test_nonempty_section_is_not_hidden_on_frontend(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $this->set_outer(self::PERSON_ONE);

        vgpc_test_same(
            true,
            $this->adapter()->filter_products_section_render(true, $this->section('vg-person-products-section')),
            'A marked section with canonical Product results must remain visible.'
        );
    }

    public function test_legacy_product_and_event_relationships_do_not_create_reverse_membership(): void
    {
        $this->fixture();
        $this->add_product(self::PRODUCT_ONE, 'manual');
        $this->add_product(self::PRODUCT_TWO, 'event', self::EVENT);
        $this->add_post(self::EVENT, 'tc_events');
        $GLOBALS['vgpc_test_meta'][self::PRODUCT_ONE]['produk_medewerkers'] = [self::PERSON_ONE];
        $GLOBALS['vgpc_test_meta'][self::PRODUCT_ONE]['product_people_override'] = [self::PERSON_ONE];
        $GLOBALS['vgpc_test_meta'][self::PRODUCT_ONE]['_event_name'] = self::EVENT;
        $GLOBALS['vgpc_test_meta'][self::PRODUCT_TWO]['produk_medewerkers'] = [self::PERSON_ONE];
        $GLOBALS['vgpc_test_meta'][self::EVENT]['event_medewerkers'] = [self::PERSON_ONE];
        $GLOBALS['vgpc_test_meta'][self::EVENT]['medewerker'] = [self::PERSON_ONE];
        $this->set_outer(self::PERSON_ONE);

        vgpc_test_same(
            [0],
            $this->adapter()->filter_product_query_vars([], $this->query_settings(), 'loop', 'block')['post__in'] ?? null,
            'Legacy Product People, Event, override, and Medewerker metadata must not create reverse membership.'
        );
    }

    public function test_register_adds_only_the_expected_bricks_filters(): void
    {
        $this->fixture();
        $this->adapter()->register();

        vgpc_test_same(4, $GLOBALS['vgpc_test_filters']['bricks/posts/query_vars'][0]['accepted_args'] ?? null, 'The query adapter must accept four Bricks arguments.');
        vgpc_test_same(2, $GLOBALS['vgpc_test_filters']['bricks/element/render'][0]['accepted_args'] ?? null, 'The section adapter must accept two Bricks arguments.');
        foreach ([
            'bricks/dynamic_tags_list' => ['register_role_tag', 1],
            'bricks/dynamic_data/render_tag' => ['render_role_tag', 3],
            'bricks/dynamic_data/render_content' => ['render_role_content', 3],
            'bricks/frontend/render_data' => ['render_role_content', 2],
        ] as $hook => [$method, $args]) {
            $filter = $GLOBALS['vgpc_test_filters'][$hook][0] ?? [];
            vgpc_test_same($method, $filter['callback'][1] ?? null, $hook . ' callback');
            vgpc_test_same($args, $filter['accepted_args'] ?? null, $hook . ' arguments');
        }
    }

    public function test_role_tag_does_not_scan_all_products_for_the_person(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE, self::PRODUCT_TWO]);
        $this->set_outer(self::PERSON_ONE);
        foreach ([self::PRODUCT_ONE, self::PRODUCT_TWO] as $id) {
            $GLOBALS['vgpc_test_product_visibility'][$id] = ['visible', true];
        }
        $GLOBALS['vgpc_test_product_model_reads'] = [];
        $adapter = $this->adapter();
        vgpc_test_same('Aanbieder', $adapter->render_role_tag('vg_person_product_roles', get_post(self::PRODUCT_ONE)), 'Canonical card role.');
        vgpc_test_same([self::PRODUCT_ONE], $GLOBALS['vgpc_test_product_model_reads'], 'A card reads only its Product model.');
        $GLOBALS['vgpc_test_product_visibility'][self::PRODUCT_ONE] = ['visible', false];
        vgpc_test_same('', $adapter->render_role_tag('vg_person_product_roles', get_post(self::PRODUCT_ONE)), 'A later native veto is effective in the same request.');
    }

    public function test_stale_preview_cannot_override_the_outer_person_for_a_shared_product(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $this->add_contribution(self::CONTRIBUTION_BASE + 1, self::PRODUCT_ONE, self::PERSON_TWO, 0);
        $role = vgpc_test_add_term('Skrywer', 'skrywer', 0, 'product_role');
        wp_set_object_terms(self::CONTRIBUTION_BASE + 1, [$role->term_id], 'product_role');
        VGPC_TestPersonProductsBricksDatabase::$page_data = ['preview_or_post_id' => self::PERSON_ONE];
        $this->set_outer(self::PERSON_TWO);
        $adapter = $this->adapter();
        $product = get_post(self::PRODUCT_ONE);
        $this->set_outer(self::PERSON_ONE);
        vgpc_test_same('Aanbieder', $adapter->render_role_tag('vg_person_product_roles', $product), 'Person A sees only their own role.');
        $this->set_outer(self::PERSON_TWO);
        vgpc_test_same('Skrywer', $adapter->render_role_tag('{vg_person_product_roles}', $product), 'The real frontend Person owns the role.');
        vgpc_test_same('Role: Skrywer', $adapter->render_role_content('Role: {vg_person_product_roles}', $product), 'The content callback resolves the registered token.');
        vgpc_test_same('ordinary text', $adapter->render_role_content('ordinary text', $product), 'Unrelated content passes through.');
        vgpc_test_same('', $adapter->render_role_tag('vg_person_product_roles', $product, 'link'), 'Roles are text only.');
        vgpc_test_same('', $adapter->render_role_tag('vg_person_product_roles', get_post(self::PERSON_TWO)), 'A non-Product tag object fails closed.');
        vgpc_test_same('', $adapter->render_role_tag('vg_person_product_roles', (object) ['ID' => self::PRODUCT_ONE, 'post_type' => 'product']), 'An ambiguous tag object fails closed.');
        $GLOBALS['vgpc_person_products_test_queried_object'] = (object) ['ID' => self::PERSON_TWO, 'post_type' => 'person'];
        vgpc_test_same('', $adapter->render_role_tag('vg_person_product_roles', $product), 'An ambiguous queried Person fails closed.');
        $GLOBALS['vgpc_person_products_test_is_singular'] = false;
        $GLOBALS['post'] = get_post(self::PERSON_TWO);
        vgpc_test_same('', $adapter->render_role_tag('vg_person_product_roles', $product), 'Archives and async renders cannot borrow a Person from the global post.');
    }

    public function test_contextual_roles_use_the_exact_canonical_pair(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $this->add_product(self::PRODUCT_TWO, 'manual');
        $this->add_contribution(self::CONTRIBUTION_BASE + 1, self::PRODUCT_TWO, self::PERSON_TWO, 0);

        $roles = [];
        foreach (array_slice(ProductRoleVocabulary::approved_terms(), 0, 2, true) as $slug => $name) {
            $term = get_term_by('slug', $slug, ProductRoleVocabulary::TAXONOMY)
                ?: vgpc_test_add_term($name, $slug, 0, ProductRoleVocabulary::TAXONOMY);
            $roles[] = $term->term_id;
        }
        wp_set_object_terms(self::CONTRIBUTION_BASE, $roles, 'product_role');
        $this->set_outer(self::PERSON_ONE);

        vgpc_test_same('Aanbieder, Skrywer', $this->adapter()->render_role_tag('vg_person_product_roles', get_post(self::PRODUCT_ONE), 'text'), 'Product presentation contract');
        vgpc_test_same('', $this->adapter()->render_role_tag('vg_person_product_roles', get_post(self::PRODUCT_TWO), 'text'), 'Product presentation contract');
        vgpc_test_same('post_title', $this->adapter()->render_role_tag('post_title', get_post(self::PRODUCT_ONE), 'text'), 'Product presentation contract');
    }

    public function test_event_role_annotation_cannot_supply_membership(): void
    {
        $this->fixture();
        acf_add_local_field_group([
            'key' => 'group_person_products_event_test',
            'fields' => [
                ['key' => 'field_person_products_event', 'name' => 'event_participation_event'],
                ['key' => 'field_person_products_event_person', 'name' => 'event_participation_person'],
                ['key' => 'field_person_products_event_order', 'name' => 'event_participation_display_order'],
            ],
        ]);
        $this->add_post(self::EVENT, 'tc_events');
        $this->add_product(self::PRODUCT_ONE, 'event', self::EVENT);
        $this->add_post(801, 'event_participation');
        $GLOBALS['vgpc_test_meta'][801] = [
            'event_participation_event' => self::EVENT,
            'event_participation_person' => self::PERSON_ONE,
            'event_participation_display_order' => 3,
        ];
        $this->set_outer(self::PERSON_ONE);
        $adapter = $this->adapter();
        $product = get_post(self::PRODUCT_ONE);

        vgpc_test_same([self::PRODUCT_ONE], $adapter->filter_product_query_vars([], $this->query_settings(), 'loop', 'block')['post__in'], 'Active Event membership renders without a Product annotation.');
        vgpc_test_same('', $adapter->render_role_content('{vg_person_product_roles}', $product), 'Unannotated Event membership has no Product role.');
        $this->add_contribution(self::CONTRIBUTION_BASE, self::PRODUCT_ONE, self::PERSON_ONE, 0);
        vgpc_test_same('Aanbieder', $adapter->render_role_content('{vg_person_product_roles}', $product), 'A canonical Product annotation supplies the label.');
        get_post(801)->post_status = 'draft';
        vgpc_test_same('', $adapter->render_role_content('{vg_person_product_roles}', $product), 'Stale Product annotations cannot render after Event membership withdrawal.');
        vgpc_test_same([0], $adapter->filter_product_query_vars([], $this->query_settings(), 'loop', 'block')['post__in'], 'Stale annotations cannot supply membership.');
        get_post(801)->post_status = 'publish';
        vgpc_test_same('Aanbieder', $adapter->render_role_content('{vg_person_product_roles}', $product), 'Restoring Event membership restores the annotation.');
    }

    public function test_password_and_catalog_exclusion_do_not_leave_an_empty_section(): void
    {
        $this->fixture();
        $this->add_manual_products(self::PERSON_ONE, [self::PRODUCT_ONE]);
        $this->set_outer(self::PERSON_ONE);
        $product = get_post(self::PRODUCT_ONE);
        $product->post_password = 'protected';
        $adapter = $this->adapter();
        $section = $this->section('vg-person-products-section');
        vgpc_test_same([0], $adapter->filter_product_query_vars([], $this->query_settings(), 'loop', 'block')['post__in'], 'Product presentation contract');
        vgpc_test_same(false, $adapter->filter_products_section_render(true, $section), 'Product presentation contract');
        $product->post_password = '';
        $product->viewable = false;
        vgpc_test_same(false, $this->adapter()->filter_products_section_render(true, $section), 'A non-viewable Product fails closed.');
        $product->viewable = true;
        foreach ([
            'visible' => [['visible', true], true],
            'catalog' => [['catalog', true], true],
            'search despite permissive filter' => [['search', true], false],
            'hidden despite permissive filter' => [['hidden', true], false],
            'stock or native filter excludes' => [['visible', false], false],
            'invalid state' => [['unsupported', true], false],
            'missing model' => ['missing', false],
            'model exception' => ['error', false],
        ] as $name => [$state, $expected]) {
            $GLOBALS['vgpc_test_product_visibility'][self::PRODUCT_ONE] = $state;
            vgpc_test_same($expected, $adapter->filter_products_section_render(true, $section), $name);
            vgpc_test_same($expected ? [self::PRODUCT_ONE] : [0], $adapter->filter_product_query_vars([], $this->query_settings(), 'loop', 'block')['post__in'], $name);
        }
        $GLOBALS['vgpc_test_product_visibility'][self::PRODUCT_ONE] = ['visible', true];
        unset($GLOBALS['vgpc_test_taxonomies']['product_visibility']);
        vgpc_test_same(false, $this->adapter()->filter_products_section_render(true, $section), 'Unavailable taxonomy must fail closed.');
        register_taxonomy('product_visibility', ['product']);
        $adapter = $this->adapter();
        get_post(self::PERSON_ONE)->post_password = 'protected';
        vgpc_test_same(false, $adapter->filter_products_section_render(true, $section), 'Product presentation contract');
    }

    private function set_outer(int $id): void
    {
        $GLOBALS['vgpc_person_products_test_is_singular'] = true;
        $GLOBALS['vgpc_person_products_test_queried_object'] = get_post($id);
    }

    private function adapter(): PersonProductsBricks
    {
        if (! class_exists(PersonProductsBricks::class)) {
            throw new RuntimeException('PersonProductsBricks has not been implemented.');
        }

        return new PersonProductsBricks(new ProductContributionRepository());
    }

    private function fixture(): void
    {
        vgpc_test_reset();
        register_taxonomy('product_visibility', ['product']);
        $GLOBALS['vgpc_test_product_visibility'] = [];
        $GLOBALS['vgpc_test_product_model_reads'] = [];
        VGPC_TestPersonProductsBricksDatabase::$page_data = ['preview_or_post_id' => 0];
        $GLOBALS['vgpc_person_products_test_is_singular'] = false;
        $GLOBALS['vgpc_person_products_test_queried_object'] = null;
        $GLOBALS['vgpc_person_products_test_the_id'] = 0;
        $GLOBALS['vgpc_person_products_test_bricks_builder'] = false;
        $GLOBALS['vgpc_person_products_test_bricks_builder_call'] = false;
        $GLOBALS['post'] = null;

        acf_add_local_field_group([
            'key' => 'group_person_products_bricks_test',
            'fields' => [
                ['key' => 'field_person_products_mode', 'name' => 'product_people_mode'],
                ['key' => 'field_person_products_source_event', 'name' => 'produk_bron_event'],
                ['key' => 'field_person_products_product', 'name' => 'product_contribution_product'],
                ['key' => 'field_person_products_person', 'name' => 'product_contribution_person'],
                ['key' => 'field_person_products_order', 'name' => 'product_contribution_display_order'],
            ],
        ]);

        $this->add_post(self::PERSON_ONE, 'person');
        $this->add_post(self::PERSON_TWO, 'person');
        $this->add_post(self::PRODUCT_ONE, 'product');
        $this->add_post(self::PRODUCT_TWO, 'product');
        $this->add_post(self::PRODUCT_THREE, 'product');
        $this->add_post(self::NON_PERSON_POST, 'post');
    }

    /** @param list<int> $product_ids */
    private function add_manual_products(int $person_id, array $product_ids): void
    {
        $offset = 0;
        foreach ($product_ids as $product_id) {
            $this->add_product($product_id, 'manual');
            $this->add_contribution(
                self::CONTRIBUTION_BASE + $offset,
                $product_id,
                $person_id,
                $offset
            );
            ++$offset;
        }
    }

    private function add_product(int $product_id, string $mode, int $source_event_id = 0): void
    {
        $this->add_post($product_id, 'product');
        $GLOBALS['vgpc_test_meta'][$product_id]['product_people_mode'] = $mode;
        $GLOBALS['vgpc_test_meta'][$product_id]['produk_bron_event'] = $source_event_id;
    }

    private function add_contribution(int $id, int $product_id, int $person_id, int $display_order): void
    {
        $this->add_post($id, 'product_contribution');
        $GLOBALS['vgpc_test_meta'][$id]['product_contribution_product'] = $product_id;
        $GLOBALS['vgpc_test_meta'][$id]['product_contribution_person'] = $person_id;
        $GLOBALS['vgpc_test_meta'][$id]['product_contribution_display_order'] = $display_order;
        $role = $this->approved_role_id();
        wp_set_object_terms($id, [$role], ProductRoleVocabulary::TAXONOMY, false);
    }

    private function approved_role_id(): int
    {
        $terms = ProductRoleVocabulary::approved_terms();
        $slug = array_key_first($terms);
        $term = get_term_by('slug', $slug, ProductRoleVocabulary::TAXONOMY);
        if (! $term) {
            $term = vgpc_test_add_term($terms[$slug], $slug, 0, ProductRoleVocabulary::TAXONOMY);
        }

        return (int) $term->term_id;
    }

    private function add_post(int $id, string $post_type, string $post_status = 'publish'): void
    {
        $GLOBALS['vgpc_test_posts'][$id] = new WP_Post($id, $post_type, $post_status);
    }

    private function query_settings(): array
    {
        return ['_cssClasses' => 'vg-person-products-query'];
    }

    private function section(string|array $classes): object
    {
        return (object) ['settings' => ['_cssClasses' => $classes]];
    }

    /** @param list<int> $product_ids */
    private function canonical_query(array $product_ids): array
    {
        return [
            'post_type' => 'product',
            'post_status' => 'publish',
            'has_password' => false,
            'post__in' => $product_ids !== [] ? $product_ids : [0],
            'orderby' => 'post__in',
            'posts_per_page' => -1,
        ];
    }
}
