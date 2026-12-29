<?php
declare(strict_types=1);

use Bricks\Database;
use Voelgoed\PlatformCore\Event\EventParticipationBricks;

final class EventParticipationBricksTest
{
    public function test_unmarked_query_is_returned_unchanged(): void
    {
        $this->fixture();
        $adapter = $this->adapter();
        $query_vars = ['post_type' => 'post', 'posts_per_page' => 6];

        vgpc_test_same(
            $query_vars,
            $adapter->filter_participation_query_vars($query_vars, ['_cssClasses' => 'unrelated vg-event-participation-query-suffix'], 'x1', 'posts'),
            'An unmarked Bricks query must remain unchanged.'
        );
    }

    public function test_marked_query_without_event_context_fails_closed(): void
    {
        $this->fixture();

        $query_vars = $this->adapter()->filter_participation_query_vars(
            ['post_type' => 'event_participation'],
            ['_cssClasses' => 'some-existing-class vg-event-participation-query another-class'],
            'x1',
            'posts'
        );

        vgpc_test_same([0], $query_vars['post__in'] ?? null, 'A marked query without Event context must never query every participation.');
    }

    public function test_marked_query_with_non_event_context_fails_closed(): void
    {
        $this->fixture();
        $this->add_post(900, 'page');
        Database::$page_data = ['preview_or_post_id' => 900];

        $query_vars = $this->adapter()->filter_participation_query_vars(
            ['post_type' => 'event_participation'],
            ['_cssClasses' => 'vg-event-participation-query'],
            'x1',
            'posts'
        );

        vgpc_test_same([0], $query_vars['post__in'] ?? null, 'A marked query in a non-Event context must return a guaranteed-empty query.');
    }

    public function test_marked_event_query_delegates_membership_to_repository(): void
    {
        $this->fixture();
        $this->add_event(101);
        $this->add_event(102);
        $this->add_person(201);
        $this->add_participation(1305, 101, 201, 1);
        Database::$page_data = ['preview_or_post_id' => 101];
        $GLOBALS['vgpc_bricks_test_is_singular'] = true;
        $GLOBALS['vgpc_bricks_test_queried_object'] = $GLOBALS['vgpc_test_posts'][102];

        $query_vars = $this->adapter()->filter_participation_query_vars(
            ['post_type' => 'post'],
            ['_cssClasses' => 'vg-event-participation-query'],
            'x1',
            'posts'
        );

        vgpc_test_same([1305], $query_vars['post__in'] ?? null, 'The adapter must use the repository result for the current Event.');
        vgpc_test_same('event_participation', $query_vars['post_type'] ?? null, 'The marked query must target Event Participation posts.');
        vgpc_test_same('publish', $query_vars['post_status'] ?? null, 'The marked query must include only published participations.');
    }

    public function test_frontend_event_query_resolves_the_queried_object_without_bricks_preview(): void
    {
        $this->fixture();
        $this->add_event(101);
        $this->add_person(201);
        $this->add_participation(1305, 101, 201, 1);
        $GLOBALS['vgpc_bricks_test_is_singular'] = true;
        $GLOBALS['vgpc_bricks_test_queried_object'] = $GLOBALS['vgpc_test_posts'][101];

        $query_vars = $this->adapter()->filter_participation_query_vars(
            [],
            ['_cssClasses' => 'vg-event-participation-query'],
            'x1',
            'posts'
        );

        vgpc_test_same([1305], $query_vars['post__in'] ?? null, 'A frontend Event request must resolve the queried Event when Bricks has no preview ID.');
    }

    public function test_repository_order_is_preserved_with_post_in_ordering(): void
    {
        $this->fixture();
        $this->add_event(101);
        $this->add_person(201);
        $this->add_participation(1305, 101, 201, 10);
        $this->add_participation(1302, 101, 201, 20);
        $this->add_participation(1310, 101, 201, 30);
        Database::$page_data = ['preview_or_post_id' => 101];

        $query_vars = $this->adapter()->filter_participation_query_vars(
            [
                'post_type' => 'medewerker',
                'post_status' => 'any',
                'posts_per_page' => 6,
                'orderby' => 'menu_order',
                'order' => 'DESC',
                'meta_key' => 'event_medewerkers',
                'meta_query' => [['key' => 'event_medewerkers', 'value' => '753']],
                'tax_query' => [['taxonomy' => 'event_category', 'terms' => [16]]],
            ],
            ['_cssClasses' => 'some-existing-class vg-event-participation-query another-class'],
            'x1',
            'posts'
        );

        vgpc_test_same([
            'post_type' => 'event_participation',
            'post_status' => 'publish',
            'post__in' => [1305, 1302, 1310],
            'orderby' => 'post__in',
            'posts_per_page' => -1,
        ], $query_vars, 'The marked query must discard Bricks-inherited constraints and use only the repository-owned contract.');
    }

    public function test_empty_repository_result_cannot_query_all_participations(): void
    {
        $this->fixture();
        $this->add_event(101);
        Database::$page_data = ['preview_or_post_id' => 101];

        $query_vars = $this->adapter()->filter_participation_query_vars(
            ['post_type' => 'event_participation', 'post__in' => []],
            ['_cssClasses' => 'vg-event-participation-query'],
            'x1',
            'posts'
        );

        vgpc_test_same([0], $query_vars['post__in'] ?? null, 'An empty repository result must be replaced by a guaranteed-empty ID list.');
    }

    public function test_marked_frontend_section_renders_when_repository_has_ids(): void
    {
        $this->fixture();
        $this->add_event(101);
        $this->add_person(201);
        $this->add_participation(1305, 101, 201, 1);
        Database::$page_data = ['preview_or_post_id' => 101];

        vgpc_test_same(
            true,
            $this->adapter()->filter_participant_section_render(true, $this->section('existing-class vg-event-participants-section another-class')),
            'A marked section must render when canonical participations exist.'
        );
    }

    public function test_marked_frontend_section_is_omitted_when_repository_is_empty(): void
    {
        $this->fixture();
        $this->add_event(101);
        Database::$page_data = ['preview_or_post_id' => 101];

        vgpc_test_same(
            false,
            $this->adapter()->filter_participant_section_render(true, $this->section('vg-event-participants-section')),
            'A marked frontend section must be omitted when the repository returns no IDs.'
        );
    }

    public function test_builder_keeps_an_empty_marked_section_editable(): void
    {
        $this->fixture();
        $GLOBALS['vgpc_bricks_test_is_builder'] = true;

        vgpc_test_same(
            true,
            $this->adapter()->filter_participant_section_render(true, $this->section('vg-event-participants-section')),
            'An empty marked section must remain visible in Bricks builder context.'
        );
        $GLOBALS['vgpc_bricks_test_is_builder'] = false;
        $GLOBALS['vgpc_bricks_test_is_builder_call'] = true;
        vgpc_test_same(
            true,
            $this->adapter()->filter_participant_section_render(true, $this->section('vg-event-participants-section')),
            'An empty marked section must remain visible during Bricks builder requests.'
        );
    }

    public function test_unrelated_section_render_decision_is_unchanged(): void
    {
        $this->fixture();
        $adapter = $this->adapter();
        $section = $this->section('vg-event-participants-section-extra');

        vgpc_test_same(true, $adapter->filter_participant_section_render(true, $section), 'An unrelated section that should render must remain renderable.');
        vgpc_test_same(false, $adapter->filter_participant_section_render(false, $section), 'An unrelated section that should not render must remain omitted.');
    }

    public function test_register_adds_bricks_hooks_with_expected_argument_counts(): void
    {
        $this->fixture();
        $adapter = $this->adapter();
        $adapter->register();

        vgpc_test_same(4, $GLOBALS['vgpc_test_filters']['bricks/posts/query_vars'][0]['accepted_args'] ?? null, 'The query filter must accept four Bricks arguments.');
        vgpc_test_same(2, $GLOBALS['vgpc_test_filters']['bricks/element/render'][0]['accepted_args'] ?? null, 'The section filter must accept two Bricks arguments.');
    }

    public function test_person_query_guards_and_boundaries(): void
    {
        $end = strtotime('2026-12-01T07:00:00Z');
        $cases = [
            'future linked' => [-7200, [101], [0]],
            'ongoing' => [-1800, [101], [0]],
            'one second before end' => [-1, [101], [0]],
            'exact end with eligible replay despite ordinary expiration' => [0, [0], [101]],
            'ended without replay' => [1, [0], [0], ['replay' => null]],
            'replay cleared' => [1, [0], [0], ['replay' => '']],
            'zero replay' => [1, [0], [0], ['replay' => '0']],
            'malformed replay' => [1, [0], [0], ['replay' => [301]]],
            'missing replay endpoint' => [1, [0], [0], ['replay' => '999']],
            'wrong replay type' => [1, [0], [0], ['replay' => '101']],
            'Masteriyo hidden replay' => [1, [0], [0], ['course_visible' => false]],
            'Masteriyo course unavailable' => [1, [0], [0], ['course_visible' => null]],
            'inactive participation' => [-1, [0], [0], ['participation' => 'draft']],
            'other Person' => [-1, [0], [0], ['owner' => 202]],
            'duplicate canonical pair' => [-1, [101], [0], ['duplicate' => true]],
            'missing end' => [-1, [0], [0], ['end' => '']],
            'malformed start' => [-1, [0], [0], ['start' => '2026-02-30 09:00']],
            'reversed dates' => [-1, [0], [0], ['end' => '2026-12-01 07:59']],
            'equal timestamps before' => [-1, [101], [0], ['start' => '2026-12-01 09:00']],
            'equal timestamps at end' => [0, [0], [101], ['start' => '2026-12-01 09:00']],
            'multi-day / postponed' => [3600, [101], [0], ['end' => '2026-12-03 09:00']],
            'wrong Person context' => [-1, [0], [0], ['context' => 101]],
            'no Person context' => [-1, [0], [0], ['context' => 0]],
        ];
        foreach ([201 => 'Person', 101 => 'Event', 301 => 'Course'] as $id => $type) {
            foreach (['draft', 'private', 'password', 'missing', 'wrong-type', 'not-viewable'] as $invalid) {
                $cases["$type $invalid"] = [$id === 301 ? 1 : -1, [0], [0], ['invalid' => [$id, $invalid]]];
            }
        }

        $original_time = $_SERVER['REQUEST_TIME'] ?? null;
        try {
            foreach ($cases as $name => $case) {
                [$offset, $upcoming, $previous] = $case;
                $options = $case[3] ?? [];
                $this->person_query_fixture();
                $_SERVER['REQUEST_TIME'] = $end + $offset;
                $meta = &$GLOBALS['vgpc_test_meta'];
                $posts = &$GLOBALS['vgpc_test_posts'];
                foreach (['start' => 'event_date_time', 'end' => 'event_end_date_time', 'replay' => 'event_replay_course'] as $key => $field) {
                    if (array_key_exists($key, $options)) {
                        $meta[101][$field] = $options[$key];
                    }
                }
                $meta[400]['event_participation_person'] = $options['owner'] ?? 201;
                $posts[400]->post_status = $options['participation'] ?? 'publish';
                if ($options['duplicate'] ?? false) {
                    $this->add_participation(401, 101, 201, 0);
                }
                if (array_key_exists('course_visible', $options)) {
                    $GLOBALS['vgpc_replay_visibility'][301] = $options['course_visible'];
                }
                if (isset($options['invalid'])) {
                    [$id, $invalid] = $options['invalid'];
                    match ($invalid) {
                        'draft', 'private' => $posts[$id]->post_status = $invalid,
                        'password' => $posts[$id]->post_password = 'protected',
                        'missing' => $posts[$id] = null,
                        'wrong-type' => $posts[$id]->post_type = 'page',
                        'not-viewable' => $posts[$id]->viewable = false,
                    };
                }
                $context = $options['context'] ?? 201;
                $this->assert_person_query($name . ' Upcoming', $upcoming, $context, false);
                $this->assert_person_query($name . ' Previous', $previous, $context, true);
            }

            $this->person_query_fixture();
            foreach ([103 => '07:30', 104 => '07:30', 102 => '07:45'] as $id => $time) {
                $GLOBALS['vgpc_test_posts'][$id] = new WP_Post($id, 'tc_events');
                $GLOBALS['vgpc_test_meta'][$id] = array_replace($GLOBALS['vgpc_test_meta'][101], ['event_date_time' => "2026-12-01 $time"]);
                $this->add_participation(500 + $id, $id, 201, 0);
            }
            $_SERVER['REQUEST_TIME'] = $end - 1;
            $this->assert_person_query('ascending date then ID', [103, 104, 102, 101], 201, false);
            $_SERVER['REQUEST_TIME'] = $end;
            $this->assert_person_query('descending date then ID', [101, 102, 103, 104], 201, true);

            $GLOBALS['vgpc_test_meta'][101]['event_end_date_time'] = '2026-12-01 10:00';
            $this->assert_person_query('postponement takes effect in same request', [101], 201, false);
            $GLOBALS['vgpc_test_posts'][101]->post_status = 'draft';
            $this->assert_person_query('cancelled Event withdrawn', [0], 201, false);
        } finally {
            $this->fixture();
            unset($GLOBALS['vgpc_replay_visibility']);
            if ($original_time === null) {
                unset($_SERVER['REQUEST_TIME']);
            } else {
                $_SERVER['REQUEST_TIME'] = $original_time;
            }
        }
    }

    public function test_person_replay_respects_native_catalog_visibility(): void
    {
        $original_time = $_SERVER['REQUEST_TIME'] ?? null;
        try {
            foreach ([
                'no assigned terms' => [false, [101]],
                'ordinary visible' => [[new WP_Term('free'), new WP_Term('featured')], [101]],
                'catalog only' => [[new WP_Term('exclude-from-search')], [101]],
                'search only' => [[new WP_Term('exclude-from-catalog')], [0]],
                'hidden' => [[new WP_Term('exclude-from-search'), new WP_Term('exclude-from-catalog')], [0]],
                'malformed terms' => [[new WP_Term('')], [0]],
                'foreign term' => [[new WP_Term('free', 'other_taxonomy')], [0]],
                'unavailable terms' => [new WP_Error('visibility_unavailable'), [0]],
                'unregistered taxonomy' => [false, [0]],
            ] as $name => [$terms, $expected]) {
                $this->person_query_fixture();
                $_SERVER['REQUEST_TIME'] = strtotime('2026-12-01T07:00:00Z');
                if ($name === 'unregistered taxonomy') {
                    unset($GLOBALS['vgpc_test_taxonomies']['course_visibility']);
                }
                $GLOBALS['vgpc_replay_terms'][301]['course_visibility'] = $terms;
                $this->assert_person_query($name, $expected, 201, true);
            }
        } finally {
            unset($GLOBALS['vgpc_replay_terms'], $GLOBALS['vgpc_replay_visibility']);
            if ($original_time === null) {
                unset($_SERVER['REQUEST_TIME']);
            } else {
                $_SERVER['REQUEST_TIME'] = $original_time;
            }
        }
    }

    public function test_person_loop_context_rejects_ambiguous_outer_objects(): void
    {
        try {
            $this->person_query_fixture();
            $GLOBALS['vgpc_bricks_test_queried_object'] = (object) ['term_id' => 201];
            vgpc_test_same(0, EventParticipationBricks::person_event_context_id(), 'Archive ID must never become Person context.');
            $GLOBALS['vgpc_bricks_test_queried_object'] = $GLOBALS['vgpc_test_posts'][201];
            $GLOBALS['vgpc_bricks_test_is_singular'] = true;
            vgpc_test_same(201, EventParticipationBricks::person_event_context_id(), 'Singular Person context.');
            $GLOBALS['vgpc_bricks_test_is_builder_call'] = true;
            Database::$page_data = ['preview_or_post_id' => 301];
            $this->assert_person_query('non-Person preview', [0], EventParticipationBricks::person_event_context_id(), false);
            Database::$page_data = ['preview_or_post_id' => 201];
            vgpc_test_same(201, EventParticipationBricks::person_event_context_id(), 'Builder Person context.');
        } finally {
            $this->fixture();
            unset($GLOBALS['vgpc_replay_visibility']);
        }
    }

    private function person_query_fixture(): void
    {
        $this->fixture();
        acf_add_local_field_group([
            'key' => 'group_vg_event_replay',
            'fields' => [['key' => 'field_vg_event_replay_course', 'name' => 'event_replay_course']],
        ]);
        foreach ([201 => 'person', 202 => 'person', 101 => 'tc_events', 301 => 'mto-course'] as $id => $type) {
            $GLOBALS['vgpc_test_posts'][$id] = new WP_Post($id, $type);
        }
        register_taxonomy('course_visibility', ['mto-course']);
        $GLOBALS['vgpc_replay_visibility'] = [301 => true];
        $GLOBALS['vgpc_test_meta'][101] = [
            'event_date_time' => '2026-12-01 08:00',
            'event_end_date_time' => '2026-12-01 09:00',
            'event_replay_course' => '301',
            'hide_event_after_expiration' => '1',
        ];
        $this->add_participation(400, 101, 201, 0);
    }

    private function assert_person_query(string $name, array $ids, int $person_id, bool $previous): void
    {
        vgpc_test_same([
            'post_type' => 'tc_events',
            'post_status' => 'publish',
            'has_password' => false,
            'post__in' => $ids,
            'orderby' => 'post__in',
            'posts_per_page' => -1,
        ], EventParticipationBricks::person_event_query($person_id, $previous), $name);
    }

    private function fixture(): void
    {
        vgpc_test_reset();
        Database::$page_data = [];
        $GLOBALS['vgpc_bricks_test_queried_object'] = null;
        $GLOBALS['vgpc_bricks_test_current_post_id'] = 0;
        $GLOBALS['vgpc_bricks_test_is_singular'] = false;
        $GLOBALS['vgpc_bricks_test_is_builder'] = false;
        $GLOBALS['vgpc_bricks_test_is_builder_call'] = false;

        acf_add_local_field_group([
            'key' => 'group_event_participation_bricks_test',
            'fields' => [
                ['key' => 'field_event_participation_event', 'name' => 'event_participation_event'],
                ['key' => 'field_event_participation_person', 'name' => 'event_participation_person'],
                ['key' => 'field_event_participation_display_order', 'name' => 'event_participation_display_order'],
            ],
        ]);
    }

    private function adapter(): EventParticipationBricks
    {
        if (! class_exists(EventParticipationBricks::class)) {
            throw new RuntimeException('EventParticipationBricks has not been implemented.');
        }

        return new EventParticipationBricks();
    }

    private function add_event(int $id): void
    {
        $this->add_post($id, 'tc_events');
    }

    private function add_person(int $id): void
    {
        $this->add_post($id, 'person');
    }

    private function add_post(int $id, string $post_type, string $post_status = 'publish'): void
    {
        $GLOBALS['vgpc_test_posts'][$id] = (object) [
            'ID' => $id,
            'post_type' => $post_type,
            'post_status' => $post_status,
        ];
    }

    private function add_participation(int $id, int $event_id, int $person_id, int $display_order): void
    {
        $this->add_post($id, 'event_participation');
        $GLOBALS['vgpc_test_meta'][$id]['event_participation_event'] = $event_id;
        $GLOBALS['vgpc_test_meta'][$id]['event_participation_person'] = $person_id;
        $GLOBALS['vgpc_test_meta'][$id]['event_participation_display_order'] = $display_order;
    }

    private function section(string $class_token): object
    {
        return (object) ['settings' => ['_cssClasses' => $class_token]];
    }
}
