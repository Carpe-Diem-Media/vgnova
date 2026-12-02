<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Product;

defined('ABSPATH') || exit;

/** Adapts canonical Person Product results to the marked Bricks consumer. */
final class PersonProductsBricks
{
    private const QUERY_MARKER = 'vg-person-products-query';

    private const SECTION_MARKER = 'vg-person-products-section';

    private const ROLE_TAG = 'vg_person_product_roles';

    private ProductContributionRepository $repository;

    public function __construct(?ProductContributionRepository $repository = null)
    {
        $this->repository = $repository ?? new ProductContributionRepository();
    }

    public function register(): void
    {
        add_filter('bricks/posts/query_vars', [$this, 'filter_product_query_vars'], 10, 4);
        add_filter('bricks/element/render', [$this, 'filter_products_section_render'], 10, 2);
        add_filter('bricks/dynamic_tags_list', [$this, 'register_role_tag']);
        add_filter('bricks/dynamic_data/render_tag', [$this, 'render_role_tag'], 10, 3);
        add_filter('bricks/dynamic_data/render_content', [$this, 'render_role_content'], 10, 3);
        add_filter('bricks/frontend/render_data', [$this, 'render_role_content'], 10, 2);
    }

    /** Replace only the marked Bricks query with ordered canonical Product IDs. */
    public function filter_product_query_vars(
        array $query_vars,
        array $settings,
        string $element_id,
        string $element_name
    ): array {
        if (! $this->has_exact_css_class_token($settings, self::QUERY_MARKER)) {
            return $query_vars;
        }

        $product_ids = $this->products_for_current_person();

        return [
            'post_type' => ProductContributionRepository::PRODUCT_POST_TYPE,
            'post_status' => ProductContributionRepository::ACTIVE_STATUS,
            'has_password' => false,
            'post__in' => $product_ids !== [] ? $product_ids : [0],
            'orderby' => 'post__in',
            'posts_per_page' => -1,
        ];
    }

    /** Hide the marked Person Products section on the frontend when no Products exist. */
    public function filter_products_section_render(bool $render_element, object $element): bool
    {
        $settings = isset($element->settings) && is_array($element->settings)
            ? $element->settings
            : [];
        if (! $this->has_exact_css_class_token($settings, self::SECTION_MARKER)) {
            return $render_element;
        }

        if ($this->is_builder_context()) {
            return $render_element;
        }

        return $this->products_for_current_person() !== []
            ? $render_element
            : false;
    }

    /** Public rendering requires the outer queried Person, never a loop/global post. */
    private function resolve_current_person_id(): int
    {
        if (function_exists('bricks_is_builder_call') && bricks_is_builder_call()
            && class_exists(\Bricks\Database::class)) {
            $id = $this->positive_id(\Bricks\Database::$page_data['preview_or_post_id'] ?? 0);
            return $id > 0 && current_user_can('edit_post', $id) ? $id : 0;
        }

        $post = is_singular('person') ? get_queried_object() : null;
        return $post instanceof \WP_Post && $post->post_type === ProductContributionRepository::PERSON_POST_TYPE
            ? $post->ID
            : 0;
    }

    /** @return list<int> */
    private function products_for_current_person(): array
    {
        return array_column($this->presentable_associations(), 'product_id');
    }

    public function register_role_tag(array $tags): array
    {
        $tags[] = [
            'name' => '{' . self::ROLE_TAG . '}',
            'label' => 'Person: Product roles',
            'group' => 'Voelgoed',
        ];

        return $tags;
    }

    public function render_role_tag(mixed $tag, mixed $post, string $context = 'text'): mixed
    {
        if ($tag !== self::ROLE_TAG && $tag !== '{' . self::ROLE_TAG . '}') {
            return $tag;
        }
        if ($context !== 'text' || ! ($post instanceof \WP_Post)
            || ($post->post_type ?? null) !== ProductContributionRepository::PRODUCT_POST_TYPE) {
            return '';
        }

        $product_id = $this->positive_id($post->ID);
        $person_id = $this->resolve_current_person_id();
        if (! $this->is_public_endpoint($person_id, ProductContributionRepository::PERSON_POST_TYPE)
            || ! $this->is_presentable_product($product_id)) {
            return '';
        }

        // Use the same canonical association projection as the reverse query, narrowed to this card.
        foreach ($this->repository->associations_for_product($product_id) as $association) {
            if ($association['person_id'] !== $person_id) {
                continue;
            }

            $labels = [];
            foreach ($association['product_role_ids'] as $role_id) {
                $term = get_term($role_id, ProductRoleVocabulary::TAXONOMY);
                if (is_object($term) && ! is_wp_error($term)) {
                    $labels[] = esc_html($term->name);
                }
            }

            return implode(', ', $labels);
        }

        return '';
    }

    public function render_role_content(mixed $content, mixed $post, string $context = 'text'): mixed
    {
        $token = '{' . self::ROLE_TAG . '}';
        if (! is_string($content) || ! str_contains($content, $token)) {
            return $content;
        }

        return str_replace($token, $this->render_role_tag($token, $post, $context), $content);
    }

    /** @return array<int, array{product_id:int,person_id:int,product_role_ids:list<int>,display_order:int,membership_source:string}> */
    private function presentable_associations(): array
    {
        $person_id = $this->resolve_current_person_id();
        if (! $this->is_public_endpoint($person_id, ProductContributionRepository::PERSON_POST_TYPE)) {
            return [];
        }
        $associations = [];
        foreach ($this->repository->associations_for_person($person_id) as $association) {
            $product_id = $association['product_id'];
            if ($this->is_presentable_product($product_id)) {
                $associations[$product_id] = $association;
            }
        }

        return $associations;
    }

    private function is_presentable_product(int $id): bool
    {
        return $this->is_public_endpoint($id, ProductContributionRepository::PRODUCT_POST_TYPE)
            && $this->is_visible_catalog_product($id);
    }

    private function is_public_endpoint(int $id, string $type): bool
    {
        $post = $id > 0 ? get_post($id) : null;
        return $post instanceof \WP_Post
            && $post->post_type === $type
            && $post->post_status === 'publish'
            && $post->post_password === ''
            && is_post_publicly_viewable($post);
    }

    private function is_visible_catalog_product(int $id): bool
    {
        if (! function_exists('wc_get_product') || ! taxonomy_exists('product_visibility')) {
            return false;
        }

        try {
            $product = wc_get_product($id);
            // Person cards are catalog placements. Keep the native stock and visibility-filter checks too.
            return $product instanceof \WC_Product
                && $product->get_id() === $id
                && in_array($product->get_catalog_visibility(), ['visible', 'catalog'], true)
                && $product->is_visible();
        } catch (\Exception) {
            return false;
        }
    }

    private function positive_id(mixed $value): int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }
        if (is_string($value) && ctype_digit($value)) {
            $post_id = (int) $value;
            return $post_id > 0 ? $post_id : 0;
        }

        return 0;
    }

    private function has_exact_css_class_token(array $settings, string $marker): bool
    {
        $classes = $settings['_cssClasses'] ?? '';
        if (is_string($classes)) {
            $tokens = preg_split('/\s+/', trim($classes), -1, PREG_SPLIT_NO_EMPTY);
            return is_array($tokens) && in_array($marker, $tokens, true);
        }

        if (is_array($classes)) {
            foreach ($classes as $class_name) {
                if (is_string($class_name) && $class_name === $marker) {
                    return true;
                }
            }
        }

        return false;
    }

    private function is_builder_context(): bool
    {
        return (function_exists('bricks_is_builder') && bricks_is_builder())
            || (function_exists('bricks_is_builder_call') && bricks_is_builder_call());
    }
}
