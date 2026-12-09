<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Event;

defined('ABSPATH') || exit;

/** Adds read-only context and native links to the Tickera Event editor. */
final class EventEditorRelatedRecordsAdmin
{
    public const META_BOX_ID = 'vgpc-event-related-records';
    public const EVENT_CONTEXT_QUERY_ARG = 'vg_event_id';

    private const EVENT_POST_TYPE = 'tc_events';
    private const PRODUCT_POST_TYPE = 'product';
    private const TICKET_FLAG_META = '_tc_is_ticket';
    private const TICKET_EVENT_META = '_event_name';
    private const FCM_OPTIONS_PAGE = 'featured-content-manager';

    private const LIVE_PRODUCT_STATUSES = ['publish', 'draft', 'pending', 'private', 'future'];

    private const FEATURED_PILLARS = [
        'Nuwe Jy' => 'featured_nuwe_jy',
        'Geloof' => 'featured_geloof',
        'Self' => 'featured_self',
        'Werk & Geld' => 'featured_werk_geld',
        'Ouerskap' => 'featured_ouerskap',
        'Huwelik' => 'featured_huwelik',
        'Mensstories' => 'featured_mensstories',
    ];

    private ?EventParticipationRepository $repository;

    public function __construct(?EventParticipationRepository $repository = null)
    {
        $this->repository = $repository
            ?? (class_exists(EventParticipationRepository::class) ? new EventParticipationRepository() : null);
    }

    public function register(): void
    {
        add_action('add_meta_boxes_tc_events', [$this, 'register_meta_box'], 10, 1);
        add_filter(
            'acf/load_value/key=' . EventParticipationAdmin::EVENT_FIELD_KEY,
            [$this, 'preselect_participation_event'],
            10,
            3
        );
        add_filter('default_post_metadata', [$this, 'provide_ticket_product_defaults'], 10, 5);
    }

    public function register_meta_box(object $post): void
    {
        add_meta_box(
            self::META_BOX_ID,
            'Related records',
            [$this, 'render_related_records'],
            self::EVENT_POST_TYPE,
            'normal',
            'default'
        );
    }

    public function render_related_records(object $post): void
    {
        $event_id = (int) ($post->ID ?? 0);
        $event = $event_id > 0 ? get_post($event_id) : false;
        if (
            ! is_object($event)
            || ($post->post_type ?? null) !== self::EVENT_POST_TYPE
            || ($event->post_type ?? null) !== self::EVENT_POST_TYPE
            || ! current_user_can('edit_post', $event_id)
        ) {
            return;
        }

        if (($event->post_status ?? null) === 'auto-draft') {
            echo '<div class="vgpc-event-related-records"><p class="description">Save the Event draft before adding related records.</p></div>';
            return;
        }

        $event = $this->editable_saved_event($event_id);
        if (! $event) {
            return;
        }

        echo '<div class="vgpc-event-related-records">';
        $this->render_participations($event_id);
        $this->render_ticket_products($event_id);
        $this->render_featured_content($event_id);
        echo '</div>';
    }

    /** Supply an Event hint only while ACF loads a new Event Participation form. */
    public function preselect_participation_event(mixed $value, mixed $post_id, array $field): mixed
    {
        if (! $this->is_empty_value($value) || $this->has_submitted_participation_event()) {
            return $value;
        }
        $current_post_id = $this->current_new_editor_post_id(EventParticipationRepository::POST_TYPE);
        if ($current_post_id <= 0 || $this->post_reference_id($post_id) !== $current_post_id) {
            return $value;
        }

        $event_id = $this->context_event_id();
        return $this->editable_saved_event($event_id) ? $event_id : $value;
    }

    /** Provide form-only defaults to Tickera Bridge's native WooCommerce product fields. */
    public function provide_ticket_product_defaults(
        mixed $default,
        int $object_id,
        string $meta_key,
        bool $single,
        string $meta_type
    ): mixed {
        if (
            $meta_type !== 'post'
            || ! in_array($meta_key, [self::TICKET_FLAG_META, self::TICKET_EVENT_META], true)
            || ! $this->is_empty_value($default)
            || ! class_exists('TC_WooCommerce_Bridge')
            || (function_exists('metadata_exists') && metadata_exists('post', $object_id, $meta_key))
        ) {
            return $default;
        }

        if ($this->current_new_editor_post_id(self::PRODUCT_POST_TYPE) !== $object_id) {
            return $default;
        }

        $event_id = $this->context_event_id();
        if (! $this->editable_saved_event($event_id)) {
            return $default;
        }

        $value = $meta_key === self::TICKET_FLAG_META ? 'yes' : (string) $event_id;
        return $single ? $value : [$value];
    }

    private function render_participations(int $event_id): void
    {
        echo '<h3>Event participants</h3>';
        if (
            ! $this->repository
            || ! function_exists('get_field')
            || ! function_exists('acf_get_field')
            || ! acf_get_field(EventParticipationAdmin::EVENT_FIELD_KEY)
            || ! acf_get_field(EventParticipationAdmin::PERSON_FIELD_KEY)
            || ! function_exists('get_post_type_object')
            || ! get_post_type_object(EventParticipationRepository::POST_TYPE)
        ) {
            echo '<p class="description">Event Participation records are unavailable.</p>';
            return;
        }

        $participation_ids = $this->repository->live_participations_for_event($event_id);
        $visible_count = 0;
        if ($participation_ids !== []) {
            echo '<ul>';
            foreach ($participation_ids as $participation_id) {
                $participation = get_post($participation_id);
                if (
                    ! is_object($participation)
                    || ($participation->post_type ?? null) !== EventParticipationRepository::POST_TYPE
                    || in_array((string) ($participation->post_status ?? ''), ['trash', 'auto-draft'], true)
                    || ! current_user_can('edit_post', $participation_id)
                ) {
                    continue;
                }

                $person_id = $this->post_reference_id(get_field(EventParticipationRepository::PERSON_FIELD, $participation_id));
                $person_label = $this->readable_person_title($person_id);
                $edit_url = get_edit_post_link($participation_id);
                echo '<li>';
                if (is_string($edit_url) && $edit_url !== '') {
                    echo '<a href="' . esc_url($edit_url) . '">' . esc_html($person_label) . '</a>';
                } else {
                    echo esc_html($person_label);
                }
                echo ' <span class="post-state">' . esc_html($this->post_status_label($participation)) . '</span>';
                $roles = $this->participation_role_names($participation_id);
                if ($roles !== []) {
                    echo ' <span class="description">Roles: ' . esc_html(implode(', ', $roles)) . '</span>';
                }
                echo '</li>';
                ++$visible_count;
            }
            echo '</ul>';
        }

        if ($visible_count === 0) {
            echo '<p class="description">No editable Event Participation records are available.</p>';
        }

        if ($this->can_create_post_type(EventParticipationRepository::POST_TYPE)) {
            echo '<p><a class="button" href="' . esc_url($this->new_post_url(EventParticipationRepository::POST_TYPE, $event_id)) . '">Add participant</a></p>';
        }
    }

    private function render_ticket_products(int $event_id): void
    {
        echo '<h3>Ticket products</h3>';
        $product_type = function_exists('get_post_type_object')
            ? get_post_type_object(self::PRODUCT_POST_TYPE)
            : false;
        if (! $product_type || ! function_exists('get_posts') || ! function_exists('get_post_meta')) {
            echo '<p class="description">WooCommerce products are unavailable.</p>';
            return;
        }

        $products = get_posts([
            'post_type' => self::PRODUCT_POST_TYPE,
            'post_status' => self::LIVE_PRODUCT_STATUSES,
            'posts_per_page' => -1,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
            'meta_query' => [
                'relation' => 'AND',
                ['key' => self::TICKET_FLAG_META, 'value' => 'yes', 'compare' => '='],
                ['key' => self::TICKET_EVENT_META, 'value' => $event_id, 'compare' => '='],
            ],
        ]);

        $visible_count = 0;
        if ($products !== []) {
            echo '<ul>';
            foreach ($products as $product_reference) {
                $product_id = $this->post_reference_id($product_reference);
                $product = $product_id > 0 ? get_post($product_id) : false;
                if (
                    ! is_object($product)
                    || ($product->post_type ?? null) !== self::PRODUCT_POST_TYPE
                    || ! in_array((string) ($product->post_status ?? ''), self::LIVE_PRODUCT_STATUSES, true)
                    || (string) get_post_meta($product_id, self::TICKET_FLAG_META, true) !== 'yes'
                    || (string) get_post_meta($product_id, self::TICKET_EVENT_META, true) !== (string) $event_id
                    || ! current_user_can('edit_post', $product_id)
                ) {
                    continue;
                }

                $edit_url = get_edit_post_link($product_id);
                echo '<li>';
                if (is_string($edit_url) && $edit_url !== '') {
                    echo '<a href="' . esc_url($edit_url) . '">' . esc_html(get_the_title($product_id)) . '</a>';
                } else {
                    echo esc_html(get_the_title($product_id));
                }
                echo ' <span class="post-state">' . esc_html($this->post_status_label($product)) . '</span>';
                echo '</li>';
                ++$visible_count;
            }
            echo '</ul>';
        }

        if ($visible_count === 0) {
            echo '<p class="description">No editable ticket products are available.</p>';
        }

        if (! class_exists('TC_WooCommerce_Bridge')) {
            echo '<p class="description">Tickera Bridge ticket controls are unavailable.</p>';
        } elseif ($this->can_create_post_type(self::PRODUCT_POST_TYPE)) {
            echo '<p><a class="button" href="' . esc_url($this->new_post_url(self::PRODUCT_POST_TYPE, $event_id)) . '">Add ticket product</a></p>';
        }
    }

    private function render_featured_content(int $event_id): void
    {
        echo '<h3>Featured content</h3>';
        if (! function_exists('acf_get_options_page') || ! function_exists('get_field')) {
            echo '<p class="description">Featured Content Manager is unavailable.</p>';
            return;
        }

        $options_page = acf_get_options_page(self::FCM_OPTIONS_PAGE);
        if (! is_array($options_page)) {
            echo '<p class="description">Featured Content Manager is unavailable.</p>';
            return;
        }

        $capability = $options_page['capability'] ?? null;
        if (! is_string($capability) || $capability === '' || ! current_user_can($capability)) {
            echo '<p class="description">Featured Content settings are restricted.</p>';
            return;
        }

        $selected_pillars = [];
        foreach (self::FEATURED_PILLARS as $label => $field_name) {
            $selected_id = $this->post_reference_id(get_field($field_name, self::FCM_OPTIONS_PAGE));
            if ($selected_id === $event_id) {
                $selected_pillars[] = $label;
            }
        }

        if ($selected_pillars === []) {
            echo '<p class="description">No canonical FCM pillars currently select this Event.</p>';
        } else {
            echo '<p>Configured for: ' . esc_html(implode(', ', $selected_pillars)) . '</p>';
        }
        echo '<p class="description">Configured selections only. The existing Featured Content resolver determines public eligibility for each placement.</p>';

        $menu_slug = $options_page['menu_slug'] ?? null;
        if (is_string($menu_slug) && $menu_slug !== '') {
            $url = admin_url('admin.php?page=' . rawurlencode($menu_slug));
            echo '<p><a href="' . esc_url($url) . '">Manage featured content</a></p>';
        }
    }

    private function editable_saved_event(int $event_id): object|false
    {
        if ($event_id <= 0) {
            return false;
        }

        $event = get_post($event_id);
        if (
            ! is_object($event)
            || ($event->post_type ?? null) !== self::EVENT_POST_TYPE
            || in_array((string) ($event->post_status ?? ''), ['trash', 'auto-draft'], true)
            || ! current_user_can('edit_post', $event_id)
        ) {
            return false;
        }

        return $event;
    }

    private function can_create_post_type(string $post_type): bool
    {
        $post_type_object = function_exists('get_post_type_object') ? get_post_type_object($post_type) : false;
        $capability = is_object($post_type_object) ? ($post_type_object->cap->create_posts ?? null) : null;
        return is_string($capability) && $capability !== '' && current_user_can($capability);
    }

    private function current_new_editor_post_id(string $post_type): int
    {
        if (
            ! is_admin()
            || ! function_exists('get_current_screen')
            || ($GLOBALS['pagenow'] ?? null) !== 'post-new.php'
            || ($_SERVER['REQUEST_METHOD'] ?? null) !== 'GET'
            || $_POST !== []
        ) {
            return 0;
        }

        $screen = get_current_screen();
        if (
            ! is_object($screen)
            || ($screen->base ?? null) !== 'post'
            || ($screen->action ?? null) !== 'add'
            || ($screen->post_type ?? null) !== $post_type
            || ! is_scalar($_GET['post_type'] ?? null)
            || (string) $_GET['post_type'] !== $post_type
            || array_key_exists('post', $_GET)
        ) {
            return 0;
        }

        $current_post = $GLOBALS['post'] ?? null;
        $post_id = is_object($current_post) ? $this->post_reference_id($current_post->ID ?? null) : 0;
        $post = $post_id > 0 ? get_post($post_id) : false;
        if (
            ! is_object($post)
            || ($post->post_type ?? null) !== $post_type
            || ($post->post_status ?? null) !== 'auto-draft'
            || ! $this->can_create_post_type($post_type)
            || ! current_user_can('edit_post', $post_id)
        ) {
            return 0;
        }

        return $post_id;
    }

    private function context_event_id(): int
    {
        $value = $_GET[self::EVENT_CONTEXT_QUERY_ARG] ?? null;
        if (! is_scalar($value)) {
            return 0;
        }

        $event_id = filter_var((string) $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return is_int($event_id) ? $event_id : 0;
    }

    private function has_submitted_participation_event(): bool
    {
        $submitted = $_POST['acf'] ?? null;
        return is_array($submitted) && array_key_exists(EventParticipationAdmin::EVENT_FIELD_KEY, $submitted);
    }

    private function is_empty_value(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    private function post_reference_id(mixed $value): int
    {
        if ($value instanceof \WP_Post) {
            $value = $value->ID;
        }
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            return 0;
        }

        return (int) $value > 0 ? (int) $value : 0;
    }

    private function readable_person_title(int $person_id): string
    {
        if ($person_id <= 0 || ! current_user_can('read_post', $person_id)) {
            return 'Person details unavailable';
        }

        $person = get_post($person_id);
        if (
            ! is_object($person)
            || ($person->post_type ?? null) !== 'person'
            || in_array((string) ($person->post_status ?? ''), ['trash', 'auto-draft'], true)
        ) {
            return 'Person details unavailable';
        }

        $title = get_the_title($person_id);
        return $title !== '' ? $title : 'Person details unavailable';
    }

    private function participation_role_names(int $participation_id): array
    {
        if (! function_exists('wp_get_post_terms')) {
            return [];
        }

        $roles = wp_get_post_terms($participation_id, EventParticipationRepository::ROLE_TAXONOMY, ['fields' => 'names']);
        return is_array($roles)
            ? array_values(array_filter(array_map('strval', $roles), static fn (string $role): bool => $role !== ''))
            : [];
    }

    private function post_status_label(object $post): string
    {
        $status = (string) ($post->post_status ?? '');
        $status_object = function_exists('get_post_status_object') ? get_post_status_object($status) : false;
        return is_object($status_object) && is_string($status_object->label ?? null)
            ? $status_object->label
            : $status;
    }

    private function new_post_url(string $post_type, int $event_id): string
    {
        $query = http_build_query([
            'post_type' => $post_type,
            self::EVENT_CONTEXT_QUERY_ARG => $event_id,
        ]);
        return admin_url('post-new.php?' . $query);
    }
}
