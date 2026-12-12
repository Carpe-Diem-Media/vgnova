<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Config\AfrikaansLabels;
use Voelgoed\PlatformCore\Services\TicketService;

if (! function_exists('wp_timezone')) {
    function wp_timezone(): DateTimeZone
    {
        return new DateTimeZone((string) ($GLOBALS['vgpc_wp_timezone'] ?? 'UTC'));
    }
}

if (! function_exists('wp_date')) {
    function wp_date(string $format, ?int $timestamp = null, ?DateTimeZone $timezone = null): string
    {
        $date = new DateTimeImmutable('@' . (string) ($timestamp ?? time()));

        return $date->setTimezone($timezone ?? wp_timezone())->format($format);
    }
}

final class VgpcTicketOrderFixture
{
    public function __construct(
        private int $id,
        private mixed $author,
        private string $email = '',
        private string $order_key = '',
        private string $status = '',
    ) {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_user_id(): mixed
    {
        return $this->author;
    }

    public function get_order_key(): string
    {
        return $this->order_key;
    }

    public function get_buyer_email(): string
    {
        return $this->email;
    }

    public function get_status(): string
    {
        return $this->status;
    }
}

final class VgpcTicketInstanceFixture
{
    public function __construct(
        private int $id,
        private int $order_id,
        private int $event_id,
        private string $owner_email = '',
        private string $status = 'valid',
    ) {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_order_id(): int
    {
        return $this->order_id;
    }

    public function get_event_id(): int
    {
        return $this->event_id;
    }

    public function get_owner_email(): string
    {
        return $this->owner_email;
    }

    public function get_status(): string
    {
        return $this->status;
    }
}

final class VgpcTicketEventFixture
{
    public function __construct(
        private int $id,
        private string $title,
        private string $start,
        private string $permalink,
    ) {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_name(): string
    {
        return $this->title;
    }

    public function get_start_date(): string
    {
        return $this->start;
    }

    public function get_permalink(): string
    {
        return $this->permalink;
    }
}

final class VgpcLocalizedMultiDayTicketEventFixture
{
    public object $details;

    public function __construct()
    {
        $this->details = (object) [
            'post_title'          => 'Meerdaggeleentheid',
            'event_date_time'     => '2099-08-15 09:00:00',
            'event_end_date_time' => '2099-08-17 17:00:00',
        ];
    }

    public function get_event_date(): string
    {
        return 'Saterdag 15 Augustus 2099 tot Maandag 17 Augustus 2099';
    }
}

final class VgpcTicketProviderFixture
{
    /** @param mixed $orders */
    public function __construct(
        private mixed $orders,
        private array $tickets,
        private array $events,
        private array $downloads = [],
    ) {
    }

    public int $requested_user_id = 0;

    public string $requested_status = '';

    public function orders(object $user): mixed
    {
        $this->requested_user_id = (int) ($user->ID ?? 0);

        return $this->orders;
    }

    public function ticket_ids(int $order_id, string $post_status): array
    {
        $this->requested_status = $post_status;

        return $this->tickets[$order_id] ?? [];
    }

    public function ticket(int $ticket_id): mixed
    {
        return $this->tickets['instances'][$ticket_id] ?? null;
    }

    public function event(int $event_id): mixed
    {
        return $this->events[$event_id] ?? null;
    }

    public function download_url(int $ticket_id): string
    {
        return (string) ($this->downloads[$ticket_id] ?? '');
    }

    public function order_url(object $order): string
    {
        $order_id = method_exists($order, 'get_id') ? $order->get_id() : ($order->ID ?? 0);

        return '/my-account/tickera-order/' . $order_id . '/';
    }
}

final class VgpcThrowingTicketProviderFixture
{
    public function orders(object $user): array
    {
        throw new RuntimeException('Tickera unavailable.');
    }
}

function tickera_apply_filters(string $name, mixed $default): mixed
{
    return $name === 'tickera_bridge_for_woocommerce_is_active'
        ? ($GLOBALS['vgpc_ticket_bridge_active'] ?? $default)
        : $default;
}

function wc_get_orders(array $args): mixed
{
    $GLOBALS['vgpc_ticket_order_queries'][] = $args;
    $query = $GLOBALS['vgpc_ticket_order_query'] ?? null;
    return $query === null ? null : $query($args);
}

final class WC_Order
{
    public function __construct(private int $id, private mixed $customer_id, private string $status = 'processing')
    {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_type(): string
    {
        return 'shop_order';
    }

    public function get_customer_id(string $context = 'view'): mixed
    {
        assert_same('edit', $context);
        return $this->customer_id;
    }

    public function get_billing_email(): string
    {
        return 'native@example.test';
    }

    public function get_status(): string
    {
        return $this->status;
    }

    public function get_view_order_url(): string
    {
        return '/my-account/view-order/' . $this->id . '/';
    }
}

function tickera_get_raw_ticket_download_link(string $field, string $field_id, int $ticket_id, bool $return): string
{
    $GLOBALS['vgpc_ticket_download_reads'][] = $ticket_id;
    return '/ticket/' . $ticket_id . '/?credential=synthetic';
}

final class VgpcNativeTickeraOrdersFixture
{
    public static mixed $requested_user_id = null;

    public static string $requested_user_email = '';

    public static int $calls = 0;
    public static ?array $tickets = null;
    public static ?array $orders = null;

    public static function get_user_orders(object $user): array
    {
        self::$requested_user_id = (int) ($user->ID ?? 0);
        self::$requested_user_email = (string) ($user->user_email ?? '');
        ++self::$calls;

        return self::$orders ?? [
            (object) [
                'ID'          => 901,
                'post_author' => self::$requested_user_id,
                'post_type'   => 'tc_orders',
                'post_status' => 'order_paid',
            ],
        ];
    }

    public static function get_tickets_ids(int $order_id, string $post_status): array
    {
        assert_same('publish', $post_status);
        $GLOBALS['vgpc_ticket_parent_reads'][] = $order_id;
        return (self::$tickets ?? [901 => [902]])[$order_id] ?? [];
    }
}

final class VgpcNativeTickeraTicketFixture
{
    public object $details;

    public function __construct(int $ticket_id)
    {
        $parents = [904 => 910, 905 => 911, 906 => 912, 907 => 999, 908 => 914, 909 => 915, 916 => 910, 918 => 1045];
        $this->details = (object) [
            'ID'          => $ticket_id,
            'post_type'   => 'tc_tickets_instances',
            'post_status' => 'publish',
            'post_parent' => $ticket_id === 917 ? null : ($parents[$ticket_id] ?? 901),
            'owner_email' => $ticket_id === 904 ? 'attendee@example.test' : '',
            'event_id'    => $ticket_id === 908 ? 123 : 903,
            'status'      => 'valid',
        ];
    }
}

final class VgpcNativeTickeraEventFixture
{
    public object $details;

    public function __construct(int $event_id)
    {
        $this->details = (object) [
            'ID'              => ($GLOBALS['vgpc_event_status'] ?? '') === 'missing' ? null : $event_id,
            'post_status'     => $GLOBALS['vgpc_event_status'] ?? 'publish',
            'post_type'       => $event_id === 903 ? 'tc_events' : 'page',
            'post_title'      => 'Native Tickera-geleentheid',
            'event_date_time' => $GLOBALS['vgpc_native_ticket_event_date'] ?? '2099-07-01 18:00:00',
        ];
    }
}

if (! function_exists('vgpc_register_native_tickera_fixtures')) {
    function vgpc_register_native_tickera_fixtures(): void
    {
        $aliases = [
            VgpcNativeTickeraOrdersFixture::class => 'Tickera\\TC_Orders',
            VgpcNativeTickeraTicketFixture::class => 'Tickera\\TC_Ticket_Instance',
            VgpcNativeTickeraEventFixture::class  => 'Tickera\\TC_Event',
        ];

        foreach ($aliases as $source => $target) {
            if (! class_exists($target)) {
                class_alias($source, $target);
            }
        }
    }
}

final class TicketServiceTest
{
    public function test_returns_owned_tickets_grouped_by_event_date_with_native_actions(): void
    {
        assert_true(class_exists(TicketService::class));

        $upcoming_event = new VgpcTicketEventFixture(701, 'Voelgoed Live', '2099-05-01 19:00:00', '/events/voelgoed-live/');
        $past_event = new VgpcTicketEventFixture(702, 'Vrouedag', '2020-08-09 10:00:00', '/events/vrouedag/');
        $provider = new VgpcTicketProviderFixture(
            [
                new VgpcTicketOrderFixture(601, 42, 'user@example.test', 'order-key-601'),
                new VgpcTicketOrderFixture(602, 99, 'other@example.test', 'order-key-602'),
            ],
            [
                601 => [801, 802],
                602 => [803],
                'instances' => [
                    801 => new VgpcTicketInstanceFixture(801, 601, 701, 'user@example.test'),
                    802 => new VgpcTicketInstanceFixture(802, 601, 702, 'user@example.test', 'used'),
                    803 => new VgpcTicketInstanceFixture(803, 602, 701, 'other@example.test'),
                ],
            ],
            [701 => $upcoming_event, 702 => $past_event],
            [801 => '/tickera/ticket/801/?sig=abc', 802 => '/tickera/ticket/802/?sig=def']
        );

        $card = (new TicketService($provider))->card(42);

        assert_same('tickets', $card['key']);
        assert_same(AfrikaansLabels::TICKETS, $card['label']);
        assert_same('available', $card['availability']);
        assert_same('upcoming', $card['items'][0]['group']);
        assert_same('past', $card['items'][1]['group']);
        assert_same('Voelgoed Live', $card['items'][0]['event_title']);
        assert_same('801', $card['items'][0]['ticket_id']);
        assert_same('used', $card['items'][1]['status']);
        assert_same('publish', $provider->requested_status);
        assert_same('/tickera/ticket/801/?sig=abc', $card['items'][0]['actions']['download']['url']);
        assert_same('/tickera/ticket/801/?sig=abc', $card['items'][0]['actions']['qr']['url']);
        assert_same('/my-account/tickera-order/601/', $card['items'][0]['actions']['order']['url']);
    }

    public function test_empty_ticket_access_uses_the_afrikaans_empty_copy(): void
    {
        $provider = new VgpcTicketProviderFixture([], [], []);

        $card = (new TicketService($provider))->card(42);

        assert_same('available', $card['availability']);
        assert_same('Geen komende kaartjies nie.', $card['summary']);
        assert_same([], $card['items']);
    }

    public function test_upcoming_tickets_sort_ascending_and_past_tickets_sort_descending(): void
    {
        $provider = new VgpcTicketProviderFixture(
            [new VgpcTicketOrderFixture(630, 42)],
            [
                630 => [830, 831, 832, 833],
                'instances' => [
                    830 => new VgpcTicketInstanceFixture(830, 630, 711),
                    831 => new VgpcTicketInstanceFixture(831, 630, 712),
                    832 => new VgpcTicketInstanceFixture(832, 630, 713),
                    833 => new VgpcTicketInstanceFixture(833, 630, 714),
                ],
            ],
            [
                711 => new VgpcTicketEventFixture(711, 'Laat komende', '2099-06-01 10:00:00', '/events/laat/'),
                712 => new VgpcTicketEventFixture(712, 'Vroeg komende', '2099-05-01 10:00:00', '/events/vroeg/'),
                713 => new VgpcTicketEventFixture(713, 'Ou verlede', '2024-01-01 10:00:00', '/events/ou/'),
                714 => new VgpcTicketEventFixture(714, 'Onlangse verlede', '2025-01-01 10:00:00', '/events/onlangse/'),
            ]
        );

        $card = (new TicketService($provider))->card(42);

        assert_same(['831', '830', '833', '832'], array_column($card['items'], 'ticket_id'));
        assert_same(['upcoming', 'upcoming', 'past', 'past'], array_column($card['items'], 'group'));
    }

    public function test_event_datetimes_preserve_the_local_date_on_a_johannesburg_site(): void
    {
        $GLOBALS['vgpc_wp_timezone'] = 'Africa/Johannesburg';
        $provider = new VgpcTicketProviderFixture(
            [new VgpcTicketOrderFixture(631, 42)],
            [
                631 => [834],
                'instances' => [834 => new VgpcTicketInstanceFixture(834, 631, 715)],
            ],
            [715 => new VgpcTicketEventFixture(715, 'Plaaslike tyd', '2099-08-15 00:30:00', '/events/plaaslik/')]
        );

        try {
            $card = (new TicketService($provider))->card(42);
        } finally {
            unset($GLOBALS['vgpc_wp_timezone']);
        }

        $expected_timestamp = new DateTimeImmutable('2099-08-15 00:30:00', new DateTimeZone('Africa/Johannesburg'));
        assert_same($expected_timestamp->getTimestamp(), $card['items'][0]['event_timestamp']);
        assert_same('2099-08-15', $card['items'][0]['event_date']);
    }

    public function test_foreign_orders_and_ticket_email_mismatches_are_omitted(): void
    {
        vgpc_set_current_user_email('user@example.test');
        $provider = new VgpcTicketProviderFixture(
            [new VgpcTicketOrderFixture(603, 42, 'user@example.test')],
            [
                603 => [804, 805],
                'instances' => [
                    804 => new VgpcTicketInstanceFixture(804, 603, 701, 'other@example.test'),
                    805 => new VgpcTicketInstanceFixture(805, 999, 701, 'user@example.test'),
                ],
            ],
            [701 => new VgpcTicketEventFixture(701, 'Moet nie verskyn nie', '2099-05-01', '/events/hidden/')]
        );

        $card = (new TicketService($provider))->card(42);

        assert_same('available', $card['availability']);
        assert_same([], $card['items']);
        vgpc_set_current_user_email('');
    }

    public function test_unassigned_orders_cannot_be_projected_by_matching_email(): void
    {
        vgpc_set_current_user_email('user@example.test');
        $provider = new VgpcTicketProviderFixture(
            [
                new VgpcTicketOrderFixture(607, null, 'user@example.test'),
                new VgpcTicketOrderFixture(608, null, 'USER@EXAMPLE.TEST'),
                new VgpcTicketOrderFixture(609, null, 'other@example.test'),
                new VgpcTicketOrderFixture(610, null, ''),
            ],
            [
                607 => [807],
                608 => [808],
                609 => [809],
                610 => [810],
                'instances' => [
                    807 => new VgpcTicketInstanceFixture(807, 607, 701, 'user@example.test'),
                    808 => new VgpcTicketInstanceFixture(808, 608, 701, 'user@example.test'),
                    809 => new VgpcTicketInstanceFixture(809, 609, 701, 'other@example.test'),
                    810 => new VgpcTicketInstanceFixture(810, 610, 701, 'user@example.test'),
                ],
            ],
            [701 => new VgpcTicketEventFixture(701, 'E-posgeskiedenis', '2099-05-01', '/events/email-history/')]
        );

        $card = (new TicketService($provider))->card(42);

        assert_same('available', $card['availability']);
        assert_same([], $card['items']);
        vgpc_set_current_user_email('');
    }

    public function test_nested_tickera_details_cannot_override_foreign_author(): void
    {
        vgpc_set_current_user_email('nested@example.test');
        vgpc_set_permalink(703, '/events/nested/');

        $matching_order = (object) [
            'ID'          => 611,
            'post_author' => 99,
            'post_name'   => 'nested-order-611',
            'details'     => (object) [
                'tc_cart_info' => [
                    'buyer_data' => ['email_post_meta' => 'nested@example.test'],
                ],
            ],
        ];
        $mismatched_order = (object) [
            'ID'          => 612,
            'post_author' => 99,
            'details'     => (object) [
                'tc_cart_info' => [
                    'buyer_data' => ['email_post_meta' => 'other@example.test'],
                ],
            ],
        ];
        $missing_email_order = (object) [
            'ID'          => 613,
            'post_author' => 99,
            'details'     => (object) ['tc_cart_info' => ['buyer_data' => []]],
        ];
        $provider = new VgpcTicketProviderFixture(
            [$matching_order, $mismatched_order, $missing_email_order],
            [
                611 => [811],
                612 => [812],
                613 => [813],
                'instances' => [
                    811 => (object) [
                        'details' => (object) [
                            'post_parent' => 611,
                            'event_id'    => 703,
                            'owner_email' => 'nested@example.test',
                            'post_status' => 'valid',
                        ],
                    ],
                    812 => (object) [
                        'details' => (object) [
                            'post_parent' => 612,
                            'event_id'    => 703,
                            'owner_email' => 'other@example.test',
                            'post_status' => 'valid',
                        ],
                    ],
                    813 => (object) [
                        'details' => (object) [
                            'post_parent' => 613,
                            'event_id'    => 703,
                            'owner_email' => 'nested@example.test',
                            'post_status' => 'valid',
                        ],
                    ],
                ],
            ],
            [703 => (object) [
                'details' => (object) [
                    'post_title'       => 'Geneste Tickera-geleentheid',
                    'event_date_time'  => '2099-06-01 18:00:00',
                ],
            ]],
            [811 => '/tickera/ticket/811/?sig=nested']
        );

        $card = (new TicketService($provider))->card(42);

        assert_same('available', $card['availability']);
        assert_same([], $card['items']);
        vgpc_set_current_user_email('');
    }

    public function test_raw_tickera_event_start_date_drives_grouping_before_localized_getter(): void
    {
        $provider = new VgpcTicketProviderFixture(
            [new VgpcTicketOrderFixture(614, 42)],
            [
                614 => [814],
                'instances' => [814 => new VgpcTicketInstanceFixture(814, 614, 708)],
            ],
            [708 => new VgpcLocalizedMultiDayTicketEventFixture()]
        );

        $card = (new TicketService($provider))->card(42);

        assert_same('available', $card['availability']);
        assert_same('upcoming', $card['items'][0]['group']);
        assert_same('2099-08-15', $card['items'][0]['event_date']);
    }

    public function test_ticket_status_comes_from_parent_order_and_maps_order_states(): void
    {
        $provider = new VgpcTicketProviderFixture(
            [
                (object) [
                    'ID'          => 620,
                    'post_author' => 42,
                    'details'     => (object) ['post_status' => 'order_paid'],
                ],
                new VgpcTicketOrderFixture(621, 42, '', 'order-key-621', 'order_cancelled'),
                new VgpcTicketOrderFixture(622, 42, '', 'order-key-622', 'order_refunded'),
            ],
            [
                620 => [820],
                621 => [821],
                622 => [822],
                'instances' => [
                    820 => (object) [
                        'details' => (object) [
                            'post_parent' => 620,
                            'event_id'    => 705,
                            'post_status' => 'valid',
                        ],
                    ],
                    821 => new VgpcTicketInstanceFixture(821, 621, 706, '', 'valid'),
                    822 => new VgpcTicketInstanceFixture(822, 622, 707, '', 'valid'),
                ],
            ],
            [
                705 => new VgpcTicketEventFixture(705, 'Betaalde geleentheid', '2099-06-02', '/events/betaal/'),
                706 => new VgpcTicketEventFixture(706, 'Gekanselleerde geleentheid', '2099-06-03', '/events/gekanselleer/'),
                707 => new VgpcTicketEventFixture(707, 'Terugbetaalde geleentheid', '2099-06-04', '/events/terugbetaal/')
            ]
        );

        $card = (new TicketService($provider))->card(42);

        assert_same('order_paid', $card['items'][0]['status']);
        assert_same('Betaal', $card['items'][0]['status_label']);
        assert_same('order_cancelled', $card['items'][1]['status']);
        assert_same('Gekanselleer', $card['items'][1]['status_label']);
        assert_same('order_refunded', $card['items'][2]['status']);
        assert_same('Terugbetaal', $card['items'][2]['status_label']);
    }

    public function test_throwing_or_malformed_provider_returns_unavailable_card(): void
    {
        $card = (new TicketService(new VgpcThrowingTicketProviderFixture()))->card(42);
        assert_same('unavailable', $card['availability']);

        $malformed = new VgpcTicketProviderFixture(new stdClass(), [], []);
        $card = (new TicketService($malformed))->card(42);
        assert_same('unavailable', $card['availability']);
    }

    public function test_requested_or_authenticated_user_mismatch_does_not_query_tickera(): void
    {
        $provider = new VgpcTicketProviderFixture([], [], []);

        $card = (new TicketService($provider))->card(99);
        assert_same('unavailable', $card['availability']);
        assert_same(0, $provider->requested_user_id);

        vgpc_set_current_user_id(0);
        try {
            $card = (new TicketService($provider))->card(42);
        } finally {
            vgpc_set_current_user_id(42);
        }

        assert_same('unavailable', $card['availability']);
        assert_same(0, $provider->requested_user_id);
    }

    public function test_external_download_and_order_urls_are_omitted(): void
    {
        $provider = new VgpcTicketProviderFixture(
            [new VgpcTicketOrderFixture(604, 42)],
            [
                604 => [806],
                'instances' => [806 => new VgpcTicketInstanceFixture(806, 604, 704)],
            ],
            [704 => new VgpcTicketEventFixture(704, 'Onveilige geleentheid', '2099-05-01', 'https://ander.example/event/')],
            [806 => 'https://ander.example/ticket/806/']
        );

        $card = (new TicketService($provider))->card(42);

        assert_false(isset($card['items'][0]['actions']['download']));
        assert_false(isset($card['items'][0]['actions']['qr']));
        assert_true(isset($card['items'][0]['actions']['order']));
        assert_same('', $card['items'][0]['event_url']);
    }

    public function test_bridge_uses_native_woo_order_history_and_persisted_ownership(): void
    {
        vgpc_register_native_tickera_fixtures();
        $GLOBALS['vgpc_ticket_bridge_active'] = true;
        vgpc_set_current_user_id(42);
        vgpc_set_current_user_email('native@example.test');
        VgpcNativeTickeraOrdersFixture::$tickets = [
            1045 => [918],
            910 => [904, 904, 916, 917],
            911 => [905],
            912 => [906],
            913 => [907],
            914 => [908],
            915 => [909],
        ];
        $orders = [
            new WC_Order(910, 42),
            new WC_Order(911, 99),
            new WC_Order(912, 0),
            new WC_Order(913, 42),
            new WC_Order(914, 42),
            new WC_Order(915, 'invalid'),
        ];
        for ($id = 1000; $id < 1045; ++$id) {
            $orders[] = new WC_Order($id, 42);
        }
        $orders[] = new WC_Order(1045, 42);
        $GLOBALS['vgpc_ticket_order_query'] = static function (array $args) use ($orders): object {
            assert_same(42, $args['customer_id']);
            assert_same('shop_order', $args['type']);
            assert_same(true, $args['paginate']);
            assert_same('ID', $args['orderby']);
            assert_same(50, $args['limit']);
            return (object) [
                'orders' => array_slice($orders, ($args['page'] - 1) * $args['limit'], $args['limit']),
                'total' => count($orders),
                'max_num_pages' => 2,
            ];
        };
        $GLOBALS['vgpc_ticket_order_queries'] = [];
        $GLOBALS['vgpc_ticket_download_reads'] = [];
        $legacy_reads = VgpcNativeTickeraOrdersFixture::$calls;
        $GLOBALS['vgpc_ticket_parent_reads'] = [];
        $GLOBALS['tc_woocommerce_bridge'] = new class {
            public function allowed_tickets_download(WC_Order $order): bool
            {
                return in_array($order->get_status(), ['processing', 'completed'], true);
            }
        };

        try {
            $service = new TicketService();
            $card = $service->card(42);

            assert_same('3 komende kaartjies, 0 vorige kaartjies', $card['summary']);
            assert_same([1, 2], array_column($GLOBALS['vgpc_ticket_order_queries'], 'page'));
            assert_same([904, 916, 918], $GLOBALS['vgpc_ticket_download_reads']);
            assert_same($legacy_reads, VgpcNativeTickeraOrdersFixture::$calls);
            assert_same([], array_values(array_intersect([911, 912, 915], $GLOBALS['vgpc_ticket_parent_reads'])));
            assert_same(['/my-account/view-order/910/', '/my-account/view-order/1045/'], array_values(array_unique(array_column($card['items'], 'order_url'))));
            assert_same('order_paid', $card['items'][0]['status']);
            assert_same('unavailable', $service->card(99)['availability']);
            assert_same(2, count($GLOBALS['vgpc_ticket_order_queries']));

            foreach ([null, (object) ['orders' => false, 'max_num_pages' => 0], (object) ['orders' => [(object) ['id' => 910]], 'max_num_pages' => 1]] as $failure) {
                $GLOBALS['vgpc_ticket_order_query'] = static fn (): mixed => $failure;
                assert_same('unavailable', $service->card(42)['availability']);
            }

            foreach (['throw', 'empty', 'repeat', 'shrink', INF, NAN, 1.5, 1e30] as $fault) {
                $GLOBALS['vgpc_ticket_order_query'] = static function (array $args) use ($orders, $fault): object {
                    $page = array_slice($orders, 0, 50);
                    if ($args['page'] === 1) {
                        return (object) ['orders' => $page, 'max_num_pages' => 2, 'total' => count($orders)];
                    }
                    return match ($fault) {
                        'throw' => throw new RuntimeException('Native query failed.'),
                        'empty' => (object) ['orders' => [], 'max_num_pages' => 2, 'total' => count($orders)],
                        'repeat' => (object) ['orders' => array_slice($page, 0, 2), 'max_num_pages' => 2, 'total' => count($orders)],
                        'shrink' => (object) ['orders' => [], 'max_num_pages' => 1, 'total' => 50],
                        default => (object) ['orders' => [], 'max_num_pages' => $fault, 'total' => count($orders)],
                    };
                };
                $unavailable = $service->card(42);
                assert_same('unavailable', $unavailable['availability']);
                assert_same([], $unavailable['items']);
            }
            assert_same($legacy_reads, VgpcNativeTickeraOrdersFixture::$calls);

            $GLOBALS['vgpc_ticket_order_query'] = static function (array $args): object {
                assert_same(42, $args['customer_id']);
                // CPT data store can return the float from WP_Query's ceil().
                return (object) ['orders' => [new WC_Order(910, 42)], 'max_num_pages' => 1.0, 'total' => 1];
            };
            VgpcNativeTickeraOrdersFixture::$tickets = [910 => [904]];
            assert_same('1 komende kaartjie, 0 vorige kaartjies', $service->card(42)['summary']);

            $GLOBALS['vgpc_wp_timezone'] = 'UTC';
            $GLOBALS['vgpc_native_ticket_event_date'] = '2099-08-15 00:30';
            $midnight = $service->card(42)['items'][0];
            assert_same(strtotime('2099-08-14T22:30:00Z'), $midnight['event_timestamp']);
            assert_same('2099-08-15', $midnight['event_date']);
            $GLOBALS['vgpc_native_ticket_event_date'] = '2099-08-14T22:30:00Z';
            assert_same('2099-08-15', $service->card(42)['items'][0]['event_date']);

            $GLOBALS['vgpc_native_ticket_event_date'] = '2020-07-01 18:00:00';
            $GLOBALS['vgpc_wp_timezone'] = 'Africa/Johannesburg';
            $legacy_card = $service->card(42);
            assert_same('0 komende kaartjies, 1 vorige kaartjie', $legacy_card['summary']);
            assert_same(strtotime('2020-07-01T18:00:00+02:00'), $legacy_card['items'][0]['event_timestamp']);

            foreach (['processing' => 'order_paid', 'completed' => 'order_paid',
                'pending' => 'order_received', 'on-hold' => 'order_received',
                'cancelled' => 'order_cancelled', 'refunded' => 'order_refunded',
                'failed' => 'unknown', 'custom' => 'unknown'] as $native_status => $expected) {
                $GLOBALS['vgpc_ticket_order_query'] = static fn (): object => (object) [
                    'orders' => [new WC_Order(910, 42, $native_status)], 'max_num_pages' => 1, 'total' => 1,
                ];
                $item = $service->card(42)['items'][0];
                assert_same($expected, $item['status']);
                assert_same($expected === 'order_paid', isset($item['actions']['download']));
            }

            $GLOBALS['vgpc_ticket_order_query'] = static fn (): object => (object) [
                'orders' => [new WC_Order(910, 42, 'processing')], 'max_num_pages' => 1, 'total' => 1,
            ];
            $GLOBALS['tc_woocommerce_bridge'] = new class {
                public function allowed_tickets_download(WC_Order $order): bool
                {
                    return false;
                }
            };
            assert_same('', $service->card(42)['items'][0]['download_url']);

            // Bridge can permit COD independently of status. The PDF handler still checks status.
            $GLOBALS['tc_woocommerce_bridge'] = new class {
                public function allowed_tickets_download(WC_Order $order): bool
                {
                    return true;
                }
            };
            $GLOBALS['vgpc_ticket_download_reads'] = [];
            foreach (['on-hold', 'cancelled', 'refunded', 'failed'] as $denied) {
                $GLOBALS['vgpc_ticket_order_query'] = static fn (): object => (object) [
                    'orders' => [new WC_Order(910, 42, $denied)], 'max_num_pages' => 1, 'total' => 1,
                ];
                $item = $service->card(42)['items'][0];
                assert_same('', $item['download_url']);
                assert_false(isset($item['actions']['qr']));
                assert_true(isset($item['actions']['order']));
            }
            assert_same([], $GLOBALS['vgpc_ticket_download_reads']);

            foreach (['draft', 'private', 'trash', 'missing'] as $visibility) {
                $GLOBALS['vgpc_event_status'] = $visibility;
                $item = $service->card(42)['items'][0];
                assert_same('Kaartjie', $item['title']);
                assert_same('', $item['event_url']);
                assert_same('', $item['event_date']);
                assert_same('undated', $item['group']);
                assert_true(isset($item['actions']['order']));
            }

            vgpc_set_current_user_id(99);
            $GLOBALS['vgpc_ticket_order_query'] = static function (array $args): object {
                assert_same(99, $args['customer_id']);
                return (object) ['orders' => [new WC_Order(910, 42)], 'max_num_pages' => 1, 'total' => 1];
            };
            $GLOBALS['vgpc_ticket_download_reads'] = [];
            assert_same([], $service->card(99)['items']);
            assert_same([], $GLOBALS['vgpc_ticket_download_reads']);

            $GLOBALS['vgpc_ticket_order_query'] = static fn (): object => (object) ['orders' => [], 'max_num_pages' => 0, 'total' => 0];
            assert_same('Geen komende kaartjies nie.', $service->card(99)['summary']);
        } finally {
            unset($GLOBALS['vgpc_ticket_bridge_active'], $GLOBALS['vgpc_ticket_order_query'], $GLOBALS['vgpc_ticket_download_reads']);
            unset($GLOBALS['vgpc_native_ticket_event_date'], $GLOBALS['vgpc_wp_timezone'], $GLOBALS['vgpc_event_status'], $GLOBALS['tc_woocommerce_bridge']);
            VgpcNativeTickeraOrdersFixture::$tickets = null;
            vgpc_set_current_user_id(42);
            vgpc_set_current_user_email('');
        }
    }

    public function test_standalone_reversals_keep_history_without_creating_ticket_links(): void
    {
        vgpc_register_native_tickera_fixtures();
        $GLOBALS['vgpc_ticket_download_reads'] = [];
        try {
            foreach (['order_paid', 'order_refunded', 'order_cancelled', 'order_fraud', 'order_received', 'order_paid'] as $status) {
                VgpcNativeTickeraOrdersFixture::$orders = [
                    (object) ['ID' => 901, 'post_type' => 'tc_orders', 'post_author' => 42, 'post_status' => $status],
                ];
                $item = (new TicketService())->card(42)['items'][0];
                assert_same($status, $item['status']);
                assert_same($status === 'order_paid', isset($item['actions']['download']));
                assert_same($status === 'order_paid', isset($item['actions']['qr']));
            }
            assert_same([902, 902], $GLOBALS['vgpc_ticket_download_reads']);
        } finally {
            VgpcNativeTickeraOrdersFixture::$orders = null;
            unset($GLOBALS['vgpc_ticket_download_reads']);
        }
    }

    public function test_native_standalone_rejects_wrong_type_and_owner_before_ticket_lookup(): void
    {
        vgpc_register_native_tickera_fixtures();
        VgpcNativeTickeraOrdersFixture::$orders = [
            (object) ['ID' => 901, 'post_type' => 'shop_order_placehold', 'post_author' => 42],
            (object) ['ID' => 902, 'post_type' => 'tc_orders', 'post_author' => 99],
            (object) ['ID' => 903, 'post_type' => 'tc_orders', 'post_author' => 0],
        ];
        $GLOBALS['vgpc_ticket_parent_reads'] = [];
        try {
            assert_same([], (new TicketService())->card(42)['items']);
            assert_same([], $GLOBALS['vgpc_ticket_parent_reads']);
        } finally {
            VgpcNativeTickeraOrdersFixture::$orders = null;
        }
    }

    public function test_native_tickera_order_query_receives_authenticated_user_id(): void
    {
        vgpc_set_current_user_email('native@example.test');
        vgpc_register_native_tickera_fixtures();

        $calls = VgpcNativeTickeraOrdersFixture::$calls;
        $card = (new TicketService())->card(42);

        assert_same(42, VgpcNativeTickeraOrdersFixture::$requested_user_id);
        assert_same('native@example.test', VgpcNativeTickeraOrdersFixture::$requested_user_email);
        assert_same($calls + 1, VgpcNativeTickeraOrdersFixture::$calls);
        assert_same('available', $card['availability']);
        assert_same('902', $card['items'][0]['ticket_id']);
        assert_same('order_paid', $card['items'][0]['status']);
        vgpc_set_current_user_email('');
    }
}
