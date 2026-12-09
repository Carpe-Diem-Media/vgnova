<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Event\EventEditorRelatedRecordsAdmin;
use Voelgoed\PlatformCore\Event\EventParticipationAdmin;
use Voelgoed\PlatformCore\Event\EventParticipationRepository;

if (! class_exists('TC_WooCommerce_Bridge')) {
    class TC_WooCommerce_Bridge
    {
    }
}

final class EventEditorRelatedRecordsAdminTest
{
    public function test_registers_the_related_records_box_on_the_native_event_editor(): void
    {
        $admin = $this->fixture();
        $admin->register();
        $this->add_post(101, 'tc_events', 'publish', 'Voelgoed Live');

        do_action('add_meta_boxes_tc_events', get_post(101));

        vgpc_test_same(1, count($GLOBALS['vgpc_test_meta_boxes']), 'The native Event editor must receive one related-records box.');
        vgpc_test_same('tc_events', $GLOBALS['vgpc_test_meta_boxes'][0]['screen'], 'The box must be registered only for Tickera Events.');
        vgpc_test_same('Related records', $GLOBALS['vgpc_test_meta_boxes'][0]['title'], 'The box must use a clear native admin title.');
    }

    public function test_lists_canonical_participations_and_products_matching_both_tickera_predicates(): void
    {
        $admin = $this->fixture();
        $this->add_post(101, 'tc_events', 'publish', 'Event');
        $this->add_post(102, 'tc_events', 'publish', 'Other Event');
        $this->add_post(201, 'person', 'publish', 'Mia & Co');
        $this->add_participation(301, 'publish', 101, 201, 'Published participation');
        $this->add_participation(302, 'draft', 101, 201, 'Draft participation');
        $this->add_participation(303, 'trash', 101, 201, 'Trashed participation');
        $this->add_participation(304, 'auto-draft', 101, 201, 'Auto draft participation');
        $this->add_participation(305, 'publish', 102, 201, 'Unrelated participation');
        $GLOBALS['vgpc_test_post_terms'][301]['event_role'] = ['Spreker'];
        $GLOBALS['vgpc_test_post_terms'][302]['event_role'] = ['Paneellid'];
        $this->add_ticket_product(501, 'publish', 101, 'Published ticket');
        $this->add_ticket_product(502, 'draft', 101, 'Draft ticket');
        $this->add_ticket_product(503, 'publish', 102, 'Unrelated ticket');
        $this->add_ticket_product(504, 'publish', 101, 'Non-ticket product', false);
        $this->add_ticket_product(505, 'trash', 101, 'Trashed ticket');
        $this->add_ticket_product(506, 'auto-draft', 101, 'Auto draft ticket');
        $this->add_ticket_product(507, 'pending', 101, 'Pending ticket');
        $GLOBALS['vgpc_test_meta'][0]['featured_nuwe_jy'] = 101;
        $GLOBALS['vgpc_test_meta'][0]['featured_self'] = 101;
        $GLOBALS['vgpc_test_meta'][0]['featured_huwelik'] = 102;
        $before_meta = $GLOBALS['vgpc_test_meta'];
        $before_inserts = $GLOBALS['vgpc_test_insert_post_calls'];

        $html = $this->render($admin, 101);

        vgpc_test_true(str_contains($html, 'Mia &amp; Co'), 'The accessible Person title must be escaped and shown.');
        vgpc_test_true(str_contains($html, 'Spreker'), 'The published participation role must be shown.');
        vgpc_test_true(str_contains($html, 'Paneellid'), 'A uniqueness-status draft participation must be shown.');
        vgpc_test_true(str_contains($html, 'Published'), 'Published product status must be identified.');
        vgpc_test_true(str_contains($html, 'Draft'), 'Draft product status must be identified.');
        vgpc_test_true(str_contains($html, 'Pending review'), 'Other permitted non-retired product status must be identified.');
        vgpc_test_true(str_contains($html, 'post.php?post=301&amp;action=edit'), 'Participation rows must use native edit links.');
        vgpc_test_true(str_contains($html, 'post.php?post=501&amp;action=edit'), 'Product rows must use native WooCommerce edit links.');
        vgpc_test_true(str_contains($html, 'post-new.php?post_type=event_participation&amp;vg_event_id=101'), 'Participant creation must use the native editor with an Event hint.');
        vgpc_test_true(str_contains($html, 'post-new.php?post_type=product&amp;vg_event_id=101'), 'Ticket product creation must use the native editor with contextual defaults.');
        vgpc_test_true(str_contains($html, 'Nuwe Jy'), 'The configured Nuwe Jy promotion must be displayed.');
        vgpc_test_true(str_contains($html, 'Self'), 'The configured Self promotion must be displayed.');
        vgpc_test_true(! str_contains($html, 'Huwelik'), 'Unselected FCM pillars must not be reported for this Event.');
        vgpc_test_true(! str_contains($html, 'Trashed participation'), 'Retired participation records must be excluded.');
        vgpc_test_true(! str_contains($html, 'Auto draft participation'), 'Participation auto-drafts must be excluded.');
        vgpc_test_true(! str_contains($html, 'Unrelated participation'), 'Other Events must not appear in the participation list.');
        vgpc_test_true(! str_contains($html, 'Unrelated ticket'), 'Products for another Event must be excluded.');
        vgpc_test_true(! str_contains($html, 'Non-ticket product'), 'Products without the Tickera ticket flag must be excluded.');
        vgpc_test_true(! str_contains($html, 'Trashed ticket'), 'Trashed products must be excluded.');
        vgpc_test_true(! str_contains($html, 'Auto draft ticket'), 'Product auto-drafts must be excluded.');
        vgpc_test_true(str_contains($html, 'Configured selections only'), 'The panel must distinguish configured options from public eligibility.');
        vgpc_test_true(str_contains($html, 'featured-content-manager'), 'Promotion management must link to the existing FCM page.');

        $product_queries = array_values(array_filter(
            $GLOBALS['vgpc_test_get_posts_calls'],
            static fn (array $args): bool => ($args['post_type'] ?? null) === 'product'
        ));
        vgpc_test_same(1, count($product_queries), 'The native product list must use one derived WordPress query.');
        vgpc_test_same(
            [
                'relation' => 'AND',
                ['key' => '_tc_is_ticket', 'value' => 'yes', 'compare' => '='],
                ['key' => '_event_name', 'value' => 101, 'compare' => '='],
            ],
            $product_queries[0]['meta_query'] ?? null,
            'The product query must require both native Tickera predicates.'
        );
        vgpc_test_same($before_meta, $GLOBALS['vgpc_test_meta'], 'Rendering the panel must not write relationship or promotion values.');
        vgpc_test_same($before_inserts, $GLOBALS['vgpc_test_insert_post_calls'], 'Rendering the panel must not create WordPress records.');
    }

    public function test_event_and_related_record_capabilities_gate_disclosure_and_creation_links(): void
    {
        $admin = $this->fixture();
        $this->add_post(101, 'tc_events', 'publish', 'Event');
        $this->add_post(201, 'person', 'publish', 'Private Person Name');
        $this->add_participation(301, 'publish', 101, 201, 'Private participation title');
        $this->add_ticket_product(501, 'publish', 101, 'Private product title');
        $GLOBALS['vgpc_test_capability_handler'] = static function (string $capability, int $object_id): bool {
            return ! (
                ($capability === 'edit_post' && in_array($object_id, [301, 501], true))
                || in_array($capability, ['create_event_participations', 'create_products', 'manage_options'], true)
            );
        };

        $html = $this->render($admin, 101);

        vgpc_test_true(! str_contains($html, 'Private Person Name'), 'A user without participation edit access must not see its Person detail.');
        vgpc_test_true(! str_contains($html, 'Private participation title'), 'A user without participation edit access must not see its title.');
        vgpc_test_true(! str_contains($html, 'Private product title'), 'A user without product edit access must not see product details.');
        vgpc_test_true(! str_contains($html, 'vg_event_id=101'), 'Creation links must be omitted when their registered create capability is missing.');
        vgpc_test_true(! str_contains($html, 'featured-content-manager'), 'FCM values and navigation must be hidden without the page capability.');
    }

    public function test_event_object_edit_capability_stops_all_related_record_disclosure(): void
    {
        $admin = $this->fixture();
        $this->add_post(101, 'tc_events', 'publish', 'Event');
        $this->add_post(201, 'person', 'publish', 'Hidden Person');
        $this->add_participation(301, 'publish', 101, 201, 'Hidden participation');
        $GLOBALS['vgpc_test_capability_handler'] = static fn (string $capability, int $object_id): bool => ! ($capability === 'edit_post' && $object_id === 101);

        vgpc_test_same('', $this->render($admin, 101), 'A user without object-level Event edit access must see no related data.');
    }

    public function test_related_records_render_only_for_the_matching_saved_event_object(): void
    {
        $admin = $this->fixture();
        $this->add_post(101, 'tc_events', 'draft', 'Saved Event');
        $this->add_post(102, 'tc_events', 'auto-draft', 'Unsaved Event');
        $this->add_post(103, 'post', 'publish', 'Not an Event');

        $unsaved_html = $this->render($admin, 102);
        vgpc_test_true(str_contains($unsaved_html, 'Save the Event draft before adding related records.'), 'An authorised unsaved Event must explain how to enable related records.');
        vgpc_test_true(! str_contains($unsaved_html, 'Add participant'), 'An unsaved Event must not expose participant creation.');
        vgpc_test_true(! str_contains($unsaved_html, 'Add ticket product'), 'An unsaved Event must not expose ticket-product creation.');

        ob_start();
        $admin->render_related_records(get_post(103));
        $wrong_type_output = (string) ob_get_clean();
        vgpc_test_same('', $wrong_type_output, 'A different post type must not expose Event-related data.');
    }

    public function test_creation_links_require_each_registered_create_capability_independently(): void
    {
        foreach ([
            ['denied' => 'create_event_participations', 'hidden' => 'post_type=event_participation', 'visible' => 'post_type=product'],
            ['denied' => 'create_products', 'hidden' => 'post_type=product', 'visible' => 'post_type=event_participation'],
        ] as $case) {
            $admin = $this->fixture();
            $this->add_post(101, 'tc_events', 'draft', 'Saved Event');
            $GLOBALS['vgpc_test_capability_handler'] = static fn (string $capability, int $object_id): bool => $capability !== $case['denied'];

            $html = $this->render($admin, 101);

            vgpc_test_true(! str_contains($html, $case['hidden']), 'A creation link must require the target type\'s own registered capability.');
            vgpc_test_true(str_contains($html, $case['visible']), 'The other creation capability must be checked independently.');
        }
    }

    public function test_participation_preselection_is_bound_to_the_current_new_auto_draft(): void
    {
        $admin = $this->fixture();
        $admin->register();
        $this->add_post(101, 'tc_events', 'draft', 'Saved draft Event');
        $this->add_post(102, 'tc_events', 'auto-draft', 'Unsaved Event');
        $this->add_post(103, 'tc_events', 'trash', 'Trashed Event');
        $this->add_post(104, 'post', 'publish', 'Not an Event');
        $this->add_post(301, 'event_participation', 'draft', 'Existing participation');
        $this->add_post(401, 'event_participation', 'auto-draft', 'Current participation auto-draft');
        $this->add_post(402, 'event_participation', 'auto-draft', 'Separate participation auto-draft');
        $this->add_post(403, 'product', 'auto-draft', 'Wrong-type editor target');
        $this->use_new_editor('event_participation', 101, 401);
        $before_meta = $GLOBALS['vgpc_test_meta'];
        $before_inserts = $GLOBALS['vgpc_test_insert_post_calls'];

        $value = apply_filters(
            'acf/load_value/key=' . EventParticipationAdmin::EVENT_FIELD_KEY,
            '',
            401,
            ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]
        );

        vgpc_test_same(101, $value, 'A saved editable Event may be preselected on a new participation form.');
        $this->use_new_editor('event_participation', 101, 403);
        vgpc_test_same('', $admin->preselect_participation_event('', 403, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'A different post type must not receive participation defaults.');
        $this->use_new_editor('event_participation', 101, 301, page: 'post.php', screen_action: 'edit');
        vgpc_test_same('', $admin->preselect_participation_event('', 301, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'An existing empty participation record must not receive the context Event.');
        $this->use_new_editor('event_participation', 101, 401);
        vgpc_test_same('', $admin->preselect_participation_event('', 402, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'A separate participation auto-draft must not receive the context Event.');
        vgpc_test_same($before_meta, $GLOBALS['vgpc_test_meta'], 'GET preselection must not persist relationship metadata.');
        vgpc_test_same($before_inserts, $GLOBALS['vgpc_test_insert_post_calls'], 'GET preselection must not create a participation record.');

        foreach ([
            ['event_id' => ['101'], 'status' => 'draft', 'type' => 'tc_events', 'allowed' => true],
            ['event_id' => '0', 'status' => 'draft', 'type' => 'tc_events', 'allowed' => true],
            ['event_id' => '-101', 'status' => 'draft', 'type' => 'tc_events', 'allowed' => true],
            ['event_id' => '102', 'status' => 'auto-draft', 'type' => 'tc_events', 'allowed' => true],
            ['event_id' => '103', 'status' => 'trash', 'type' => 'tc_events', 'allowed' => true],
            ['event_id' => '104', 'status' => 'publish', 'type' => 'post', 'allowed' => true],
        ] as $case) {
            $id = (int) (is_scalar($case['event_id']) ? $case['event_id'] : 0);
            if ($id > 0 && ! get_post($id)) {
                $this->add_post($id, $case['type'], $case['status'], 'Test Event');
            }
            $this->use_new_editor('event_participation', $case['event_id'], 401);
            vgpc_test_same('', $admin->preselect_participation_event('', 401, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'Invalid Event hints must not prefill the ACF field.');
        }

        $this->add_post(105, 'tc_events', 'publish', 'Unauthorized Event');
        $GLOBALS['vgpc_test_capability_handler'] = static fn (string $capability, int $object_id): bool => ! ($capability === 'edit_post' && $object_id === 105);
        $this->use_new_editor('event_participation', 105, 401);
        vgpc_test_same('', $admin->preselect_participation_event('', 401, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'An Event the user cannot edit must not be preselected.');

        $GLOBALS['vgpc_test_capability_handler'] = null;
        $GLOBALS['vgpc_test_capability_handler'] = static fn (string $capability, int $object_id): bool => ! ($capability === 'edit_post' && $object_id === 401);
        vgpc_test_same('', $admin->preselect_participation_event('', 401, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'A target auto-draft the user cannot edit must not receive the context Event.');
        $GLOBALS['vgpc_test_capability_handler'] = null;
        $GLOBALS['vgpc_test_capability_handler'] = static fn (string $capability, int $object_id): bool => $capability !== 'create_event_participations';
        vgpc_test_same('', $admin->preselect_participation_event('', 401, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'A user without participation creation access must not receive the context Event.');
        $GLOBALS['vgpc_test_capability_handler'] = null;
        $this->use_new_editor('event_participation', 101, 401);
        vgpc_test_same('202', $admin->preselect_participation_event('202', 401, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'An existing ACF field value must remain authoritative.');
        $this->use_new_editor('event_participation', 101, 401, page: 'post.php', screen_action: 'edit');
        vgpc_test_same('', $admin->preselect_participation_event('', 401, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'An edit screen must not receive contextual defaults.');
        $this->use_new_editor('event_participation', 101, 401, screen_action: 'edit');
        vgpc_test_same('', $admin->preselect_participation_event('', 401, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'A non-add native screen action must not receive contextual defaults.');
        $this->use_new_editor('event_participation', 101, 401, request_method: 'POST');
        $_POST['acf'] = [EventParticipationAdmin::EVENT_FIELD_KEY => ''];
        vgpc_test_same('', $admin->preselect_participation_event('', 401, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'An intentionally empty submitted Event choice must remain authoritative during a save request.');

        $this->use_new_editor('post', 101, 401);
        vgpc_test_same('', $admin->preselect_participation_event('', 401, ['key' => EventParticipationAdmin::EVENT_FIELD_KEY]), 'A non-participation editor must not receive an Event preselection.');
    }

    public function test_native_bridge_product_defaults_are_bound_to_the_current_auto_draft(): void
    {
        $admin = $this->fixture();
        $admin->register();
        $this->add_post(101, 'tc_events', 'draft', 'Saved draft Event');
        $this->add_post(501, 'product', 'auto-draft', 'Native product auto-draft');
        $this->add_post(502, 'product', 'auto-draft', 'Separate product auto-draft');
        $this->add_post(503, 'product', 'draft', 'Existing product');
        $this->add_post(504, 'event_participation', 'auto-draft', 'Wrong-type product editor target');
        $this->use_new_editor('product', 101, 501);
        $before_meta = $GLOBALS['vgpc_test_meta'];
        $before_inserts = $GLOBALS['vgpc_test_insert_post_calls'];

        vgpc_test_same('yes', get_post_meta(501, '_tc_is_ticket', true), 'The native Tickera ticket checkbox must receive a form-only default.');
        vgpc_test_same('101', (string) get_post_meta(501, '_event_name', true), 'The native Tickera Event selector must receive a form-only default.');
        vgpc_test_same(['yes'], get_post_meta(501, '_tc_is_ticket', false), 'A multi-value metadata read must receive the native array return shape.');
        vgpc_test_same(['101'], get_post_meta(501, '_event_name', false), 'A multi-value Event metadata read must receive the native array return shape.');
        vgpc_test_same('', get_post_meta(502, '_tc_is_ticket', true), 'A separate product auto-draft must not receive the context default.');
        vgpc_test_same('', get_post_meta(502, '_event_name', true), 'A separate product auto-draft must not receive the Event default.');
        vgpc_test_same('', get_post_meta(503, '_tc_is_ticket', true), 'An existing product must not receive the context default.');
        vgpc_test_same('', get_post_meta(503, '_event_name', true), 'An existing product must not receive the Event default.');
        vgpc_test_same($before_meta, $GLOBALS['vgpc_test_meta'], 'Native metadata defaults must not write ticket or Event relationships.');
        vgpc_test_same($before_inserts, $GLOBALS['vgpc_test_insert_post_calls'], 'The defaults must preserve WordPress auto-draft creation ownership.');

        $this->use_new_editor('product', 101, 503);
        vgpc_test_same('', get_post_meta(503, '_tc_is_ticket', true), 'A new-product screen must reject a non-auto-draft target.');
        $this->use_new_editor('product', 101, 504);
        vgpc_test_same('', get_post_meta(504, '_tc_is_ticket', true), 'A non-product target must not receive ticket defaults.');

        $GLOBALS['vgpc_test_meta'][501]['_tc_is_ticket'] = 'no';
        $GLOBALS['vgpc_test_meta'][501]['_event_name'] = 202;
        vgpc_test_same('no', get_post_meta(501, '_tc_is_ticket', true), 'Explicit ticket metadata must remain authoritative.');
        vgpc_test_same(202, get_post_meta(501, '_event_name', true), 'Explicit Event metadata must remain authoritative.');

        unset($GLOBALS['vgpc_test_meta'][501]['_tc_is_ticket'], $GLOBALS['vgpc_test_meta'][501]['_event_name']);
        $this->use_new_editor('product', 101, 501, page: 'post.php', screen_action: 'edit');
        vgpc_test_same('', get_post_meta(501, '_tc_is_ticket', true), 'A product edit screen must not receive contextual defaults.');
        vgpc_test_same('', get_post_meta(501, '_event_name', true), 'A product edit screen must not receive contextual Event defaults.');

        $this->use_new_editor('product', 101, 501, request_method: 'POST');
        $_POST['_tc_is_ticket'] = 'no';
        $_POST['_event_name'] = '202';
        vgpc_test_same('', apply_filters('default_post_metadata', '', 501, '_tc_is_ticket', true, 'post'), 'A save request must not receive ticket defaults.');
        vgpc_test_same('', apply_filters('default_post_metadata', '', 501, '_event_name', true, 'post'), 'A save request must not receive Event defaults.');

        foreach ([
            ['denied' => 'target', 'object_id' => 501],
            ['denied' => 'source', 'object_id' => 101],
            ['denied' => 'create', 'object_id' => 0],
        ] as $case) {
            $this->use_new_editor('product', 101, 501);
            $GLOBALS['vgpc_test_capability_handler'] = static fn (string $capability, int $object_id): bool => $case['denied'] === 'create'
                ? $capability !== 'create_products'
                : ! ($capability === 'edit_post' && $object_id === $case['object_id']);
            vgpc_test_same('', get_post_meta(501, '_tc_is_ticket', true), 'An unauthorised ' . $case['denied'] . ' object must not receive ticket defaults.');
            vgpc_test_same('', get_post_meta(501, '_event_name', true), 'An unauthorised ' . $case['denied'] . ' object must not receive Event defaults.');
        }
    }

    public function test_empty_lists_and_missing_provider_controls_are_reported_without_false_readiness(): void
    {
        $admin = $this->fixture();
        $this->add_post(101, 'tc_events', 'draft', 'Saved draft Event');
        unset($GLOBALS['vgpc_test_post_type_objects']['product']);
        unset($GLOBALS['vgpc_test_options_pages']['featured-content-manager']);

        $html = $this->render($admin, 101);

        vgpc_test_true(str_contains($html, 'No editable Event Participation records are available'), 'An empty participation list must be explicit without disclosing hidden records.');
        vgpc_test_true(str_contains($html, 'WooCommerce products are unavailable'), 'A missing WooCommerce post type must be reported safely.');
        vgpc_test_true(str_contains($html, 'Featured Content Manager is unavailable'), 'A missing FCM options page must be reported safely.');
        vgpc_test_true(! str_contains($html, 'post_type=product'), 'Unavailable WooCommerce must not produce a product creation link.');
    }

    public function test_empty_featured_options_do_not_claim_a_configured_or_eligible_promotion(): void
    {
        $admin = $this->fixture();
        $this->add_post(101, 'tc_events', 'draft', 'Saved draft Event');

        $html = $this->render($admin, 101);

        vgpc_test_true(str_contains($html, 'No canonical FCM pillars currently select this Event'), 'Empty option values must be described as canonical pillar selections.');
        vgpc_test_true(str_contains($html, 'Configured selections only'), 'The panel must distinguish options from public eligibility.');
        vgpc_test_true(! str_contains($html, 'Configured for:'), 'Empty options must not produce a configured promotion label.');
    }

    private function fixture(): EventEditorRelatedRecordsAdmin
    {
        vgpc_test_reset();
        acf_add_local_field_group([
            'key' => 'group_vg_event_editor_related_records_test',
            'fields' => [
                ['key' => EventParticipationAdmin::EVENT_FIELD_KEY, 'name' => EventParticipationRepository::EVENT_FIELD],
                ['key' => EventParticipationAdmin::PERSON_FIELD_KEY, 'name' => EventParticipationRepository::PERSON_FIELD],
                ['key' => 'field_vg_event_editor_featured_nuwe_jy', 'name' => 'featured_nuwe_jy'],
                ['key' => 'field_vg_event_editor_featured_geloof', 'name' => 'featured_geloof'],
                ['key' => 'field_vg_event_editor_featured_self', 'name' => 'featured_self'],
                ['key' => 'field_vg_event_editor_featured_werk_geld', 'name' => 'featured_werk_geld'],
                ['key' => 'field_vg_event_editor_featured_ouerskap', 'name' => 'featured_ouerskap'],
                ['key' => 'field_vg_event_editor_featured_huwelik', 'name' => 'featured_huwelik'],
                ['key' => 'field_vg_event_editor_featured_mensstories', 'name' => 'featured_mensstories'],
            ],
        ]);
        $GLOBALS['vgpc_test_post_type_objects'] = [
            'event_participation' => (object) ['cap' => (object) ['create_posts' => 'create_event_participations']],
            'product' => (object) ['cap' => (object) ['create_posts' => 'create_products']],
        ];
        $GLOBALS['vgpc_test_options_pages']['featured-content-manager'] = [
            'menu_slug' => 'featured-content-manager',
            'capability' => 'manage_options',
        ];

        return new EventEditorRelatedRecordsAdmin();
    }

    private function render(EventEditorRelatedRecordsAdmin $admin, int $event_id): string
    {
        $event = get_post($event_id);
        ob_start();
        $admin->render_related_records($event);
        return (string) ob_get_clean();
    }

    private function add_post(int $id, string $post_type, string $status, string $title): void
    {
        $GLOBALS['vgpc_test_posts'][$id] = (object) [
            'ID' => $id,
            'post_type' => $post_type,
            'post_status' => $status,
            'post_title' => $title,
        ];
    }

    private function add_participation(int $id, string $status, int $event_id, int $person_id, string $title): void
    {
        $this->add_post($id, EventParticipationRepository::POST_TYPE, $status, $title);
        $GLOBALS['vgpc_test_meta'][$id][EventParticipationRepository::EVENT_FIELD] = $event_id;
        $GLOBALS['vgpc_test_meta'][$id][EventParticipationRepository::PERSON_FIELD] = $person_id;
    }

    private function add_ticket_product(int $id, string $status, int $event_id, string $title, bool $is_ticket = true): void
    {
        $this->add_post($id, 'product', $status, $title);
        $GLOBALS['vgpc_test_meta'][$id]['_tc_is_ticket'] = $is_ticket ? 'yes' : 'no';
        $GLOBALS['vgpc_test_meta'][$id]['_event_name'] = $event_id;
    }

    private function use_new_editor(
        string $post_type,
        mixed $event_id,
        int $target_id,
        string $page = 'post-new.php',
        string $screen_action = 'add',
        string $request_method = 'GET'
    ): void
    {
        $GLOBALS['vgpc_test_screen'] = (object) ['base' => 'post', 'post_type' => $post_type, 'action' => $screen_action];
        $GLOBALS['pagenow'] = $page;
        $_GET = [
            'post_type' => $post_type,
            'vg_event_id' => $event_id,
        ];
        if ($page === 'post.php') {
            $_GET['post'] = $target_id;
        }
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = $request_method;
        $GLOBALS['post'] = get_post($target_id);
    }
}
