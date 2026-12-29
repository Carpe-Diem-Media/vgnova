<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Taxonomy;

defined('ABSPATH') || exit;

/** Enforces the commercial facts used by Article publication and opted-in listings. */
final class CommercialContext
{
    public const TAXONOMY = 'commercial_context';
    public const CLASSIFICATION_FIELD = 'field_vg_commercial_context';
    public const PARTNER_FIELD = 'field_vg_article_vennoot';
    public const PARTNER_META = 'article_vennoot';
    private const HISTORICAL_CREDIT_TAG = 'vg_article_historical_vennoot_credit';
    private const PARTNER_STATUS = 'vennoot_status';

    public const TERMS = [
        'editorial' => 'Redaksioneel',
        'promosie' => 'Promosie',
        'leefstyl' => 'Leefstyl',
        'eie-promosie' => 'Eie promosie',
    ];

    /** @var array<int, string> */
    private array $locks = [];

    public function register(): void
    {
        add_filter('bricks/dynamic_tags_list', [$this, 'register_historical_credit_tag']);
        add_filter('bricks/dynamic_data/render_tag', [$this, 'render_historical_credit_tag'], 10, 3);
        add_filter('bricks/dynamic_data/render_content', [$this, 'render_historical_credit_content'], 10, 3);
        add_filter('bricks/frontend/render_data', [$this, 'render_historical_credit_content'], 10, 2);
        add_filter('wp_insert_post_data', [$this, 'guard_post_data'], PHP_INT_MAX, 2);
        add_filter('rest_pre_insert_post', [$this, 'guard_rest_post'], 10, 2);
        add_filter('rest_request_before_callbacks', [$this, 'guard_partner_rest_single'], 10, 3);
        add_filter('rest_vennoot_query', [$this, 'scope_partner_rest_collection'], 10, 2);
        add_filter('rest_post_search_query', [$this, 'scope_public_discovery']);
        add_filter('wp_sitemaps_posts_query_args', [$this, 'scope_partner_sitemaps'], 10, 2);
        add_action('pre_get_posts', [$this, 'scope_native_search']);
        add_filter('pre_delete_post', [$this, 'guard_permanent_delete'], 10, 2);
        add_filter('voelgoed/platform_core/future_post_can_publish', [$this, 'can_publish_future'], 10, 3);
        add_action('add_term_relationship', [$this, 'guard_term_write'], 10, 3);
        add_action('delete_term_relationships', [$this, 'guard_term_write'], 10, 3);
        add_filter('add_post_metadata', [$this, 'guard_meta_add'], 10, 4);
        add_filter('update_post_metadata', [$this, 'guard_meta_update'], 10, 4);
        add_filter('delete_post_metadata', [$this, 'guard_meta_delete'], 10, 5);
        add_filter('update_post_metadata_by_mid', [$this, 'guard_meta_by_id'], 10, 4);
        add_filter('delete_post_metadata_by_mid', [$this, 'guard_meta_delete_by_id'], 10, 2);
        add_filter('pre_insert_term', [$this, 'guard_term_insert'], 10, 3);
        add_filter('wp_update_term_data', [$this, 'guard_term_edit'], 10, 3);
        add_action('pre_delete_term', [$this, 'guard_term_delete'], 10, 2);
        add_filter('posts_where', [$this, 'filter_commercial_where'], 10, 2);
        add_filter('bricks/posts/query_vars', [$this, 'commercial_bricks_query'], 10, 2);
        add_filter('bricks/element/render', [$this, 'show_active_partner_link'], 10, 2);
        add_filter('the_posts', [$this, 'hide_ineligible_partner_single'], 10, 2);
        add_action('shutdown', [$this, 'release_locks'], PHP_INT_MAX);
    }

    /** WordPress writes status before applying tax_input, meta_input and ACF fields. */
    public function guard_post_data(array $data, array $input): array
    {
        $id = (int) ($input['ID'] ?? 0);
        $previous = $id > 0 ? get_post($id) : null;
        $target_type = $data['post_type'] ?? '';
        if (in_array('vennoot', [$target_type, $previous->post_type ?? ''], true)) {
            if (!$this->lock_post($id)) {
                $this->reject('This Vennoot is busy. Retry after the other save finishes.', 503);
            }
            if ($id > 0 && $target_type !== 'vennoot' && (get_post($id)->post_type ?? '') === 'vennoot') {
                $this->require_unreferenced_partner($id);
            }
        }
        if ($target_type !== 'post' && ($previous->post_type ?? '') !== 'post') {
            return $data;
        }

        if (!$this->lock_post($id)) {
            $this->reject('This Article is busy. Retry after the other save finishes.', 503);
        }

        if (($data['post_type'] ?? '') !== 'post') {
            $this->reject('An Article cannot be converted to another post type through this save.');
        }

        $acf = isset($_POST['acf']) && is_array($_POST['acf']) ? wp_unslash($_POST['acf']) : [];
        $error = $this->publication_error($id, $data['post_status'] ?? '', $input, $acf, $retryable);
        if ($error !== null) {
            $this->reject($error, $retryable ? 503 : 409);
        }

        return $data;
    }

    public function guard_rest_post(object $prepared, object $request): object
    {
        if (is_wp_error($prepared)) {
            return $prepared;
        }
        $id = (int) ($prepared->ID ?? $request->get_param('id'));
        if (!$this->lock_post($id)) {
            return new \WP_Error('vg_commercial_busy', 'This Article is busy. Retry the save.', ['status' => 503]);
        }

        $previous = $id > 0 ? get_post($id) : null;
        $status = $prepared->post_status ?? $previous->post_status ?? 'draft';
        $input = [
            'tax_input' => $request->has_param(self::TAXONOMY)
                ? [self::TAXONOMY => $request->get_param(self::TAXONOMY)]
                : [],
            'meta_input' => (array) $request->get_param('meta'),
        ];
        $error = $this->publication_error($id, $status, $input, (array) $request->get_param('acf'), $retryable);

        return $error === null
            ? $prepared
            : new \WP_Error('vg_commercial_publication', $error, ['status' => $retryable ? 503 : 409]);
    }

    /** Keep the native public Vennoot REST single consistent with the frontend route. */
    public function guard_partner_rest_single(mixed $response, array $handler, object $request): mixed
    {
        if ($response !== null || !in_array($request->get_method(), ['GET', 'HEAD'], true)) {
            return $response;
        }

        $type = get_post_type_object('vennoot');
        if (!$type || !$type->show_in_rest) {
            return $response;
        }
        $namespace = $type->rest_namespace ?: 'wp/v2';
        $base = $type->rest_base ?: 'vennoot';
        $prefix = preg_quote('/' . $namespace . '/' . $base . '/', '~');
        if (!preg_match('~^' . $prefix . '([1-9][0-9]*)/?$~D', $request->get_route(), $matches)) {
            return $response;
        }

        $id = (int) $matches[1];
        if ($request->get_param('context') === 'edit' && current_user_can('edit_post', $id)) {
            return $response;
        }
        return $this->partner_is_public($id)
            ? $response
            : new \WP_Error('rest_post_invalid_id', 'Invalid post ID.', ['status' => 404]);
    }

    public function scope_partner_rest_collection(array $vars, object $request): array
    {
        $type = get_post_type_object('vennoot');
        if ($request->get_param('context') !== 'edit' || !$type || !current_user_can($type->cap->edit_posts)) {
            $vars['vg_public_vennote'] = true;
            $vars['suppress_filters'] = false;
            $vars['cache_results'] = false;
        }

        return $vars;
    }

    /** Scope native REST search, including mixed-type requests. */
    public function scope_public_discovery(array $vars): array
    {
        $vars['vg_public_partner_discovery'] = true;
        $vars['suppress_filters'] = false;
        // Eligibility depends on postmeta. Do not reuse a cached list of eligible IDs.
        $vars['cache_results'] = false;
        return $vars;
    }

    public function scope_partner_sitemaps(array $vars, string $type): array
    {
        return $type === 'vennoot' ? $this->scope_public_discovery($vars) : $vars;
    }

    public function scope_native_search(object $query): void
    {
        if (!is_admin() && $query->is_main_query() && $query->is_search()) {
            foreach ($this->scope_public_discovery([]) as $key => $value) {
                $query->set($key, $value);
            }
        }
    }

    private function require_unreferenced_partner(int $id): void
    {
        global $wpdb;
        // Include Articles in every status, including Trash, until their edges are cleared.
        $reference = $wpdb->get_var($wpdb->prepare(
            "SELECT article.ID FROM {$wpdb->postmeta} AS attribution
             INNER JOIN {$wpdb->posts} AS article ON article.ID = attribution.post_id
             WHERE article.post_type = 'post' AND attribution.meta_key = %s
               AND BINARY attribution.meta_value = %s LIMIT 1",
            self::PARTNER_META,
            (string) $id
        ));
        if ($this->database_read_failed()) {
            $this->reject('Could not verify whether Articles reference this Vennoot. Retry the operation.', 503);
        }
        if ($reference !== null) {
            $this->reject('Articles still reference this Vennoot. Preserve the identity or clear the authorised Article attributions first.');
        }
    }

    public function guard_permanent_delete(mixed $result, object $post): mixed
    {
        if ($result === null && $post->post_type === 'post') {
            // Even an unpublished deletion must not race publication.
            $this->guard_fact_write((int) $post->ID);
        } elseif ($result === null && $post->post_type === 'vennoot') {
            if (!$this->lock_post((int) $post->ID)) {
                $this->reject('This Vennoot is busy. Retry after the other save finishes.', 503);
            }
            $this->require_unreferenced_partner((int) $post->ID);
        }

        return $result;
    }

    public function can_publish_future(bool|\WP_Error $allowed, int $id, object $post): bool|\WP_Error
    {
        if ($allowed !== true || !in_array($post->post_type, ['post', 'vennoot'], true)) {
            return $allowed;
        }
        if (($post->post_status ?? '') !== 'future') {
            return false;
        }
        if (!$this->lock_post($id)) {
            return new \WP_Error('vg_commercial_future_retry', 'Could not acquire the Article or Vennoot publication lock.');
        }

        $fresh = get_post($id);
        if ($this->database_read_failed()) {
            return new \WP_Error('vg_commercial_future_retry', 'Could not read the scheduled post.');
        }
        if (($fresh->post_status ?? '') !== 'future' || $fresh->post_type !== $post->post_type) {
            return false;
        }

        // WordPress core uses wp_publish_post() here and skips the post-data filter.
        $error = $fresh->post_type === 'post' ? $this->publication_error($id, 'publish', [], [], $retryable) : null;
        return $error === null
            ? true
            : new \WP_Error($retryable ? 'vg_commercial_future_retry' : 'vg_commercial_future_policy', $error);
    }

    private function publication_error(int $id, string $status, array $input, array $acf, ?bool &$retryable = null): ?string
    {
        $retryable = false;
        if (!in_array($status, ['publish', 'future'], true)) {
            return null;
        }
        if ($id <= 0) {
            return 'Save the Article as a draft with its commercial classification before publishing.';
        }

        $old = get_post($id);
        if ($this->database_read_failed()) {
            $retryable = true;
            return 'Could not read the Article. Retry the save.';
        }
        $terms = wp_get_object_terms($id, self::TAXONOMY);
        if (is_wp_error($terms) || $this->database_read_failed()) {
            $retryable = !is_wp_error($terms) || $terms->get_error_code() !== 'invalid_taxonomy';
            return 'The stored commercial classification could not be read. Check registration and retry.';
        }

        $partner_values = get_post_meta($id, self::PARTNER_META);
        if ($this->database_read_failed()) {
            $retryable = true;
            return 'Could not read stored partner attribution. Retry the save.';
        }
        $stored_ids = array_map(static fn ($term): string => (string) $term->term_id, $terms);
        $term_inputs = (array) ($input['tax_input'] ?? []);
        $meta_inputs = (array) ($input['meta_input'] ?? []);
        if (
            (array_key_exists(self::TAXONOMY, $term_inputs)
                && !$this->same_term_selection($term_inputs[self::TAXONOMY], $stored_ids))
            || (array_key_exists(self::CLASSIFICATION_FIELD, $acf)
                && !$this->same_term_selection($acf[self::CLASSIFICATION_FIELD], $stored_ids))
            || (array_key_exists(self::TAXONOMY, $acf)
                && !$this->same_term_selection($acf[self::TAXONOMY], $stored_ids))
            || (array_key_exists(self::PARTNER_META, $meta_inputs)
                && !$this->same_partner_selection($meta_inputs[self::PARTNER_META], $partner_values))
            || (array_key_exists(self::PARTNER_FIELD, $acf)
                && !$this->same_partner_selection($acf[self::PARTNER_FIELD], $partner_values))
            || (array_key_exists(self::PARTNER_META, $acf)
                && !$this->same_partner_selection($acf[self::PARTNER_META], $partner_values))
        ) {
            return 'Save commercial changes in a draft first. Withdraw a published Article before changing its commercial facts.';
        }

        $continuing_publication = ($old->post_type ?? '') === 'post' && $old->post_status === 'publish'
            && $status === 'publish';
        if ($continuing_publication && $terms === []) {
            return null;
        }
        if (count($terms) !== 1 || $terms[0]->taxonomy !== self::TAXONOMY || !isset(self::TERMS[$terms[0]->slug])) {
            return 'Save exactly one approved commercial classification before publishing this Article.';
        }
        if ($terms[0]->slug !== 'leefstyl') {
            return null;
        }

        $partner = count($partner_values) === 1 ? $this->positive_id($partner_values[0]) : 0;
        if ($partner > 0 && !$this->lock_post($partner)) {
            $retryable = true;
            return 'This Vennoot is busy. Retry publication after the other save finishes.';
        }

        $endpoint = $partner > 0 ? get_post($partner) : null;
        if ($partner > 0 && $this->database_read_failed()) {
            $retryable = true;
            return 'Could not read the attributed Vennoot. Retry the save.';
        }
        if (($endpoint->post_type ?? '') !== 'vennoot') {
            return 'Leefstyl requires an existing Vennoot as its explicit attribution.';
        }
        if ($continuing_publication || $this->partner_is_public($partner, $retryable)) {
            return null; // Inactivity does not erase a valid historical attribution.
        }
        return $retryable
            ? 'Could not read current Vennoot eligibility. Retry the save.'
            : 'Leefstyl publication requires a published, active Vennoot. Save that attribution in a draft first.';
    }

    public function register_historical_credit_tag(array $tags): array
    {
        $tags[] = [
            'name' => '{' . self::HISTORICAL_CREDIT_TAG . '}',
            'label' => 'Article: Historical Vennoot credit',
            'group' => 'Voelgoed',
        ];
        return $tags;
    }

    public function render_historical_credit_tag(mixed $tag, mixed $post, string $context = 'text'): mixed
    {
        if ($tag !== self::HISTORICAL_CREDIT_TAG && $tag !== '{' . self::HISTORICAL_CREDIT_TAG . '}') {
            return $tag;
        }
        if ($context !== 'text' || is_preview() || wp_doing_ajax() || wp_is_serving_rest_request()
            || (function_exists('bricks_is_builder_call') && bricks_is_builder_call()) || !is_singular('post')) {
            return '';
        }

        $article = get_queried_object();
        if (!$article instanceof \WP_Post || !$post instanceof \WP_Post
            || $post->ID !== $article->ID || $post->post_type !== 'post'
            || $article->post_type !== 'post' || $article->post_status !== 'publish'
            || $article->post_password !== '' || !is_post_publicly_viewable($article)
            || $this->database_read_failed()) {
            return '';
        }

        $terms = wp_get_object_terms($article->ID, self::TAXONOMY);
        if ($this->database_read_failed() || !is_array($terms) || count($terms) !== 1
            || ($terms[0]->taxonomy ?? null) !== self::TAXONOMY || ($terms[0]->slug ?? null) !== 'leefstyl') {
            return '';
        }

        $values = get_post_meta($article->ID, self::PARTNER_META);
        if ($this->database_read_failed() || !is_array($values) || count($values) !== 1) {
            return '';
        }
        $id = $this->positive_id($values[0] ?? null);
        if ($id === 0) {
            return '';
        }

        $partner = get_post($id);
        if ($this->database_read_failed() || !$partner instanceof \WP_Post
            || $partner->post_type !== 'vennoot' || $partner->post_status !== 'publish'
            || $partner->post_password !== '' || !is_post_publicly_viewable($partner)) {
            return '';
        }

        $status = get_post_meta($id, self::PARTNER_STATUS);
        if ($this->database_read_failed() || ($status !== ['paused'] && $status !== ['expired'])) {
            return '';
        }

        $name = trim(wp_strip_all_tags($partner->post_title));
        return $name === '' ? '' : 'Oorspronklik in samewerking met ' . esc_html($name) . ' gepubliseer.';
    }

    public function render_historical_credit_content(mixed $content, mixed $post, string $context = 'text'): mixed
    {
        $token = '{' . self::HISTORICAL_CREDIT_TAG . '}';
        if (!is_string($content) || !str_contains($content, $token)) {
            return $content;
        }
        return str_replace($token, $this->render_historical_credit_tag($token, $post, $context), $content);
    }

    public function partner_is_public(int $id, ?bool &$read_failed = null): bool
    {
        $read_failed = false;
        if ($id <= 0) {
            return false;
        }

        $partner = get_post($id);
        $read_failed = $this->database_read_failed();
        if ($read_failed || ($partner->post_type ?? '') !== 'vennoot'
            || $partner->post_status !== 'publish' || $partner->post_password !== '') {
            return false;
        }

        $status = get_post_meta($id, self::PARTNER_STATUS);
        $read_failed = $this->database_read_failed();
        return !$read_failed && $status === ['active'];
    }

    private function database_read_failed(): bool
    {
        global $wpdb;
        return (string) ($wpdb->last_error ?? '') !== '';
    }

    /** Type-specific main singular query only. A filtered result reaches WordPress as a 404. */
    public function hide_ineligible_partner_single(array $posts, object $query): array
    {
        if (is_admin() || !$query->is_main_query() || !$query->is_singular() || count($posts) !== 1) {
            return $posts;
        }

        $post = $posts[0];
        if ($post->post_type !== 'vennoot' || $this->partner_is_public((int) $post->ID)) {
            return $posts;
        }

        if ($query->is_preview() && current_user_can('edit_post', (int) $post->ID)) {
            return $posts;
        }

        // the_posts runs after WP_Query has set these counts.
        $query->post_count = 0;
        $query->found_posts = 0;
        return [];
    }

    /** Apply the existing Bricks custom-class convention without changing unmarked loops. */
    public function commercial_bricks_query(array $vars, array $settings): array
    {
        $classes = $this->bricks_classes($settings);
        if (in_array('vg-vennoot-articles-query', $classes, true)) {
            $partner_id = (int) get_queried_object_id();
            $vars['vg_commercial_context'] = 'leefstyl';
            $vars['vg_article_vennoot'] = $this->partner_is_public($partner_id) ? $partner_id : 0;
        } elseif (in_array('vg-commercial-editorial-query', $classes, true)) {
            $vars['vg_commercial_context'] = 'editorial';
        } else {
            return $vars;
        }

        $vars['post_type'] = 'post';
        $vars['post_status'] = 'publish';
        $vars['suppress_filters'] = false;
        return $vars;
    }

    /** Hide only canonical active partner links. Historical credit has its own presentation. */
    public function show_active_partner_link(bool $render, object $element): bool
    {
        if (!$render || !in_array('vg-article-active-vennoot-link', $this->bricks_classes($element->settings ?? []), true)) {
            return $render;
        }

        $article = (int) get_the_ID();
        if ($article <= 0 || get_post_type($article) !== 'post') {
            return false;
        }

        $terms = wp_get_object_terms($article, self::TAXONOMY);
        $partner = get_post_meta($article, self::PARTNER_META);
        return !is_wp_error($terms) && count($terms) === 1
            && $terms[0]->taxonomy === self::TAXONOMY && $terms[0]->slug === 'leefstyl'
            && count($partner) === 1 && $this->partner_is_public($this->positive_id($partner[0]));
    }

    private function bricks_classes(array $settings): array
    {
        $classes = $settings['_cssClasses'] ?? '';
        return is_array($classes) ? $classes : (preg_split('/\s+/', trim((string) $classes)) ?: []);
    }

    /** Filter only explicitly marked queries. Count all commercial terms, including unknown terms. */
    public function filter_commercial_where(string $where, object $query): string
    {
        global $wpdb;
        if ($query->get('vg_public_vennote') === true || $query->get('vg_public_partner_discovery') === true) {
            $eligibility = $wpdb->prepare(
                "({$wpdb->posts}.post_type = 'vennoot' AND {$wpdb->posts}.post_status = 'publish'
                  AND {$wpdb->posts}.post_password = ''
                  AND EXISTS (
                      SELECT 1 FROM {$wpdb->postmeta} AS partner_status
                      WHERE partner_status.post_id = {$wpdb->posts}.ID AND partner_status.meta_key = %s
                      GROUP BY partner_status.post_id
                      HAVING COUNT(*) = 1 AND SUM(CASE WHEN BINARY partner_status.meta_value = 'active' THEN 1 ELSE 0 END) = 1
                  ))",
                self::PARTNER_STATUS
            );
            return $where . ($query->get('vg_public_vennote') === true
                ? " AND $eligibility"
                : " AND ({$wpdb->posts}.post_type <> 'vennoot' OR $eligibility)");
        }

        $context = $query->get('vg_commercial_context');
        if ($context === '' || $context === null) {
            return $where;
        }
        if (!is_string($context) || !isset(self::TERMS[$context])) {
            return $where . ' AND 1=0';
        }

        $where .= $wpdb->prepare(
            " AND {$wpdb->posts}.post_type = 'post' AND {$wpdb->posts}.post_status = 'publish'
              AND {$wpdb->posts}.post_password = ''
              AND EXISTS (
                  SELECT 1 FROM {$wpdb->term_relationships} AS relation
                  INNER JOIN {$wpdb->term_taxonomy} AS classification ON classification.term_taxonomy_id = relation.term_taxonomy_id
                  LEFT JOIN {$wpdb->terms} AS term ON term.term_id = classification.term_id
                  WHERE relation.object_id = {$wpdb->posts}.ID AND classification.taxonomy = %s
                  GROUP BY relation.object_id
                  HAVING COUNT(*) = 1 AND SUM(CASE WHEN BINARY term.slug = %s THEN 1 ELSE 0 END) = 1
              )",
            self::TAXONOMY,
            $context
        );

        $partner_value = $query->get('vg_article_vennoot');
        if ($partner_value === '' || $partner_value === null) {
            return $where;
        }

        $partner = $this->positive_id($partner_value);
        if ($context !== 'leefstyl' || !$this->partner_is_public($partner)) {
            return $where . ' AND 1=0';
        }

        return $where . $wpdb->prepare(
            " AND EXISTS (
                  SELECT 1 FROM {$wpdb->postmeta} AS attribution
                  WHERE attribution.post_id = {$wpdb->posts}.ID AND attribution.meta_key = %s
                  GROUP BY attribution.post_id
                  HAVING COUNT(*) = 1 AND SUM(CASE WHEN BINARY attribution.meta_value = %s THEN 1 ELSE 0 END) = 1
              )",
            self::PARTNER_META,
            (string) $partner
        );
    }

    public function guard_term_write(int $id, int|array $term_taxonomy_ids, string $taxonomy): void
    {
        if ($taxonomy === self::TAXONOMY) {
            $this->guard_fact_write($id);
        }
    }

    private function is_article_revision(int $id): bool
    {
        $revision = $id > 0 ? get_post($id) : null;
        if (($revision->post_type ?? '') !== 'revision' || $revision->post_status !== 'inherit') {
            return false;
        }

        $parent_id = (int) $revision->post_parent;
        return $parent_id > 0 && (get_post($parent_id)->post_type ?? '') === 'post';
    }

    public function guard_meta_add(mixed $check, int $id, string $key, mixed $value = null): mixed
    {
        $this->lock_partner_status($id, $key);
        if ($key === self::PARTNER_META && !$this->is_article_revision($id)) {
            $this->guard_fact_write($id);
            $this->lock_attribution_endpoints([], $value);
        }
        return $check;
    }

    public function guard_meta_update(mixed $check, int $id, string $key, mixed $value): mixed
    {
        $this->lock_partner_status($id, $key);
        // ACF copies metadata to a native revision after the canonical save.
        // Restoring a revision writes to the Article itself and still uses this guard.
        if ($key !== self::PARTNER_META || $this->is_article_revision($id)) {
            return $check;
        }

        if (!$this->lock_post($id)) {
            $this->reject('This Article is busy. Retry the attribution save.', 503);
        }
        $stored = get_post_meta($id, self::PARTNER_META);
        if ($this->database_read_failed()) {
            $this->reject('Could not read the existing attribution. Retry the save.', 503);
        }
        if (!$this->same_partner_selection($value, $stored)) {
            $this->guard_fact_write($id);
            $this->lock_attribution_endpoints($stored, $value);
        } elseif ($stored === [] && (get_post($id)->post_status ?? '') === 'publish') {
            return true; // Avoid creating an empty value on a public historical Article.
        }
        return $check;
    }

    public function guard_meta_delete(mixed $check, int $id, string $key, mixed $value, bool $all): mixed
    {
        $this->lock_partner_status($id, $key, $all);
        if ($key === self::PARTNER_META) {
            if ($all) {
                $this->reject('Bulk deletion of Article partner attribution is not supported.');
            }
            if ($this->is_article_revision($id)) {
                return $check;
            }
            if (!$this->lock_post($id)) {
                $this->reject('This Article is busy. Retry the attribution save.', 503);
            }
            $stored = get_post_meta($id, $key);
            if ($this->database_read_failed()) {
                $this->reject('Could not read the existing attribution. Retry the removal.', 503);
            }
            if ($stored === []) {
                return true;
            }
            $this->guard_fact_write($id);
            $this->lock_attribution_endpoints($stored, null);
        }
        return $check;
    }

    public function guard_meta_by_id(mixed $check, int $meta_id, mixed $value = null, mixed $key = null): mixed
    {
        $meta = get_metadata_by_mid('post', $meta_id);
        $this->lock_partner_status((int) ($meta->post_id ?? 0), (string) ($meta->meta_key ?? ''));
        $this->lock_partner_status((int) ($meta->post_id ?? 0), (string) $key);
        if (($meta->meta_key ?? '') === self::PARTNER_META || $key === self::PARTNER_META) {
            $this->reject('Use the Article partner field to edit attribution.');
        }
        return $check;
    }

    public function guard_meta_delete_by_id(mixed $check, int $meta_id): mixed
    {
        $meta = get_metadata_by_mid('post', $meta_id);
        $this->lock_partner_status((int) ($meta->post_id ?? 0), (string) ($meta->meta_key ?? ''));
        if (($meta->meta_key ?? '') === self::PARTNER_META && !$this->is_article_revision((int) $meta->post_id)) {
            $this->guard_fact_write((int) $meta->post_id);
            $this->lock_attribution_endpoints([$meta->meta_value], null);
        }
        return $check;
    }

    /** Lock both ends of an attribution change in ID order before WordPress writes. */
    private function lock_attribution_endpoints(array $stored, mixed $value): void
    {
        $next = $this->positive_id($value);
        if ($next === 0 && !in_array($value, [null, '', false, 0, '0'], true)) {
            $this->reject('Choose a single existing Vennoot or clear the Article attribution.');
        }

        $ids = array_unique(array_filter(array_map(fn ($item): int => $this->positive_id($item), [...$stored, $value])));
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $id) {
            if (!$this->lock_post($id)) {
                $this->reject('A Vennoot is busy. Retry the attribution save.', 503);
            }
        }

        if ($next > 0) {
            $post = get_post($next);
            if ($this->database_read_failed()) {
                $this->reject('Could not read the selected Vennoot. Retry the attribution save.', 503);
            }
            if (($post->post_type ?? '') !== 'vennoot') {
                $this->reject('Choose an existing Vennoot for this Article attribution.');
            }
        }
    }

    public function guard_term_insert(mixed $name, string $taxonomy, array $args): mixed
    {
        if ($taxonomy !== self::TAXONOMY || is_wp_error($name)) {
            return $name;
        }
        $slug = $args['slug'] ?? '';
        if (is_string($slug) && (self::TERMS[$slug] ?? null) === $name && empty($args['parent'])) {
            return $name;
        }
        return new \WP_Error('vg_commercial_vocabulary', 'Initialize the approved commercial terms with the governed seed command.');
    }

    public function guard_term_edit(array $data, int $id, string $taxonomy): array
    {
        if ($taxonomy === self::TAXONOMY && (self::TERMS[$data['slug']] ?? null) !== $data['name']) {
            $this->reject('The approved commercial term name and slug cannot be changed.');
        }
        // A simultaneous rename and re-slug to a different approved entry would
        // change existing Articles even if the resulting pair were valid.
        if ($taxonomy === self::TAXONOMY && (get_term($id, $taxonomy)->slug ?? '') !== $data['slug']) {
            $this->reject('Existing commercial classification identities cannot be changed.');
        }
        return $data;
    }

    public function guard_term_delete(int $id, string $taxonomy): void
    {
        if ($taxonomy === self::TAXONOMY) {
            $this->reject('Removing a commercial term requires a separately approved migration.');
        }
    }

    private function lock_partner_status(int $id, string $key, bool $all = false): void
    {
        if ($key !== self::PARTNER_STATUS) {
            return;
        }
        if ($all) {
            $this->reject('Bulk deletion of partnership status is not supported.');
        }
        if ($id > 0 && !$this->lock_post($id)) {
            $this->reject('This Vennoot is busy. Retry the status edit.', 503);
        }
    }

    private function guard_fact_write(int $id): void
    {
        if (!$this->lock_post($id)) {
            $this->reject('This Article is busy. Retry the commercial edit.', 503);
        }
        $post = $id > 0 ? get_post($id) : null;
        if (($post->post_type ?? '') !== 'post' || $post->post_status === 'publish') {
            $this->reject('Commercial facts can only change on an unpublished Article. Withdraw the Article before editing them.');
        }
    }

    private function same_term_selection(mixed $value, array $ids): bool
    {
        $values = array_values(array_filter((array) $value, static fn ($item): bool => $item !== '' && $item !== null && $item !== false));
        $incoming = array_map(fn ($item): string => (string) $this->positive_id($item), $values);
        return $incoming === $ids;
    }

    private function same_partner_selection(mixed $value, array $stored): bool
    {
        if ($value === null || $value === '' || $value === false) {
            return $stored === [] || $stored === [''] || $stored === [null];
        }
        $id = $this->positive_id($value);
        return $id > 0 && count($stored) === 1 && $this->positive_id($stored[0]) === $id;
    }

    private function positive_id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)) {
            return 0;
        }
        $id = (int) $value;
        return $id > 0 && (string) $id === (string) $value ? $id : 0;
    }

    /**
     * The post save, term writes and attribution writes share one lock until
     * shutdown, including the ACF callbacks after the WordPress status write.
     */
    private function lock_post(int $id): bool
    {
        if ($id <= 0 || isset($this->locks[$id])) {
            return true;
        }
        global $wpdb;
        $scope = $wpdb->posts . ':' . get_current_blog_id() . ':' . $id;
        $name = 'vgcc_' . substr(hash('sha256', ($wpdb->dbname ?? '') . ':' . $scope), 0, 55);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, 5)) !== '1') {
            return false;
        }

        $this->locks[$id] = $name;
        clean_post_cache($id);
        wp_cache_delete($id, self::TAXONOMY . '_relationships');
        return true;
    }

    public function release_locks(): void
    {
        global $wpdb;
        foreach (array_reverse($this->locks) as $name) {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
        $this->locks = [];
    }

    private function reject(string $message, int $status = 409): never
    {
        wp_die($message, 'Article commercial context', ['response' => $status]);
    }
}
