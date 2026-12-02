<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Event;

defined('ABSPATH') || exit;

/** Adapts canonical Event Participation results to the marked Bricks consumer. */
final class EventParticipationBricks
{
    private const QUERY_MARKER = 'vg-event-participation-query';

    private const SECTION_MARKER = 'vg-event-participants-section';

    private EventParticipationRepository $repository;

    /** @var array<int, list<int>> */
    private array $participation_ids_by_event = [];

    public function __construct(?EventParticipationRepository $repository = null)
    {
        $this->repository = $repository ?? new EventParticipationRepository();
    }

    /** Resolve the schedule from Tickera's stored editor wall-clock values. */
    public static function person_event_schedule(mixed $start, mixed $end): ?array
    {
        $timezone = new \DateTimeZone('Africa/Johannesburg');
        $timestamps = [];
        foreach ([$start, $end] as $value) {
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/D', $value)) {
                return null;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value, $timezone);
            if (!$date || $date->format('Y-m-d H:i') !== $value) {
                return null;
            }
            $timestamps[] = $date->getTimestamp();
        }

        return $timestamps[0] <= $timestamps[1] ? $timestamps : null;
    }

    /** Query arguments for the two signed Person profile Posts loops. */
    public static function person_event_query(int $person_id, bool $previous): array
    {
        $ids = [];
        if (self::profile_post_is_public($person_id, 'person')) {
            $now = (int) ($_SERVER['REQUEST_TIME'] ?? time());
            $repository = new EventParticipationRepository();
            foreach ($repository->events_for_person($person_id) as $event_id) {
                if (!self::profile_post_is_public($event_id, 'tc_events')) {
                    continue;
                }
                $schedule = self::person_event_schedule(
                    get_post_meta($event_id, 'event_date_time', true),
                    get_post_meta($event_id, 'event_end_date_time', true)
                );
                if ($schedule === null || ($now >= $schedule[1]) !== $previous) {
                    continue;
                }
                if ($previous && !self::replay_course_is_public($event_id)) {
                    continue;
                }
                $ids[$event_id] = $schedule[0];
            }
        }
        uksort($ids, static fn (int $a, int $b): int =>
            ($previous ? $ids[$b] <=> $ids[$a] : $ids[$a] <=> $ids[$b]) ?: ($a <=> $b)
        );

        return [
            'post_type' => 'tc_events',
            'post_status' => 'publish',
            'has_password' => false,
            'post__in' => array_keys($ids) ?: [0],
            'orderby' => 'post__in',
            'posts_per_page' => -1,
        ];
    }

    /** Resolve a signed loop's outer Person without treating an archive ID as a post. */
    public static function person_event_context_id(): int
    {
        if (function_exists('bricks_is_builder_call') && bricks_is_builder_call()
            && class_exists(\Bricks\Database::class)) {
            return (int) (\Bricks\Database::$page_data['preview_or_post_id'] ?? 0);
        }

        $post = is_singular('person') ? get_queried_object() : null;
        return $post instanceof \WP_Post ? (int) $post->ID : 0;
    }

    private static function replay_course_is_public(int $event_id): bool
    {
        $course_id = self::replay_course_id($event_id);
        if (!self::profile_post_is_public($course_id, 'mto-course') || !function_exists('masteriyo_get_course')) {
            return false;
        }

        $course = masteriyo_get_course($course_id);
        return $course instanceof \Masteriyo\Models\Course
            && $course->is_visible()
            && self::replay_course_is_catalog_eligible($course_id);
    }

    private static function replay_course_is_catalog_eligible(int $course_id): bool
    {
        // Masteriyo 3.5.1 reads these terms but lacks the model setter used to hydrate visibility.
        // A Person replay card is a catalog placement, even if the Course has a direct public URL.
        $taxonomy = 'course_visibility';
        if (!taxonomy_exists($taxonomy)) {
            return false;
        }

        $terms = get_the_terms($course_id, $taxonomy);
        if ($terms === false) {
            return true;
        }
        if (!is_array($terms)) {
            return false;
        }

        foreach ($terms as $term) {
            if (!$term instanceof \WP_Term || $term->taxonomy !== $taxonomy || $term->name === ''
                || $term->name === 'exclude-from-catalog') {
                return false;
            }
        }

        return true;
    }

    private static function replay_course_id(int $event_id): int
    {
        if (!function_exists('get_field')) {
            return 0;
        }

        $course_id = get_field('field_vg_event_replay_course', $event_id, false);
        return (is_int($course_id) || (is_string($course_id) && ctype_digit($course_id)))
            ? (int) $course_id
            : 0;
    }

    private static function profile_post_is_public(int $id, string $type): bool
    {
        $post = $id > 0 ? get_post($id) : null;

        return $post instanceof \WP_Post
            && $post->post_type === $type
            && $post->post_status === 'publish'
            && $post->post_password === ''
            && is_post_publicly_viewable($post);
    }

    public function register(): void
    {
        add_filter('bricks/posts/query_vars', [$this, 'filter_participation_query_vars'], 10, 4);
        add_filter('bricks/element/render', [$this, 'filter_participant_section_render'], 10, 2);
    }

    /** Replace only the marked Bricks query with ordered canonical participation IDs. */
    public function filter_participation_query_vars(
        array $query_vars,
        array $settings,
        string $element_id,
        string $element_name
    ): array {
        if (! $this->has_exact_css_class_token($settings, self::QUERY_MARKER)) {
            return $query_vars;
        }

        $participation_ids = array_values($this->participation_ids_for_event_context());
        return [
            'post_type' => EventParticipationRepository::POST_TYPE,
            'post_status' => EventParticipationRepository::ACTIVE_STATUS,
            'post__in' => $participation_ids !== [] ? $participation_ids : [0],
            'orderby' => 'post__in',
            'posts_per_page' => -1,
        ];
    }

    /** Hide the whole marked section on the frontend when canonical results are empty. */
    public function filter_participant_section_render(bool $render_element, object $element): bool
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

        return $this->participation_ids_for_event_context() !== []
            ? $render_element
            : false;
    }

    /** Resolve the highest-priority Bricks or WordPress post context. */
    private function resolve_current_event_id(): int
    {
        if (
            class_exists('Bricks\\Database')
            && isset(\Bricks\Database::$page_data)
            && is_array(\Bricks\Database::$page_data)
        ) {
            $preview_id = (int) (\Bricks\Database::$page_data['preview_or_post_id'] ?? 0);
            if ($preview_id > 0) {
                return $preview_id;
            }
        }

        if (function_exists('is_singular') && is_singular() && function_exists('get_queried_object')) {
            $queried_object = get_queried_object();
            $queried_id = is_object($queried_object) ? (int) ($queried_object->ID ?? 0) : 0;
            if ($queried_id > 0) {
                return $queried_id;
            }
        }

        if (function_exists('get_the_ID')) {
            $current_post_id = (int) get_the_ID();
            if ($current_post_id > 0) {
                return $current_post_id;
            }
        }

        global $post;
        return is_object($post) ? (int) ($post->ID ?? 0) : 0;
    }

    /** @return list<int> */
    private function participation_ids_for_event_context(): array
    {
        $event_id = $this->resolve_current_event_id();
        if ($event_id <= 0) {
            return [];
        }

        if (! array_key_exists($event_id, $this->participation_ids_by_event)) {
            $this->participation_ids_by_event[$event_id] = $this->repository->participations_for_event($event_id);
        }

        return $this->participation_ids_by_event[$event_id];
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
