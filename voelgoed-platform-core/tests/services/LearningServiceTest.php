<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Config\AfrikaansLabels;
use Voelgoed\PlatformCore\Services\LearningService;

final class VgpcLearningCourseFixture
{
    public function __construct(
        private int $id,
        private string $title,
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

    public function get_permalink(): string
    {
        return $this->permalink;
    }
}

final class VgpcLearningContinuingCourseFixture
{
    public int $continue_calls = 0;

    public function __construct(
        private int $id,
        private string $title,
        private string $permalink,
        private string $continue_url,
    ) {
    }

    public function get_name(): string
    {
        return $this->title;
    }

    public function get_permalink(): string
    {
        return $this->permalink;
    }

    public function continue_course_url(mixed $course_progress): string
    {
        ++$this->continue_calls;

        return $this->continue_url;
    }
}

final class VgpcLearningUserCourseFixture
{
    public function __construct(
        private int $course_id,
        private int $user_id,
        private string $status,
        private object $course,
        private string $permalink = '',
    ) {
    }

    public function get_course_id(): int
    {
        return $this->course_id;
    }

    public function get_user_id(): int
    {
        return $this->user_id;
    }

    public function get_status(): string
    {
        return $this->status;
    }

    public function get_permalink(): string
    {
        return $this->permalink;
    }

    public function get_course(): object
    {
        return $this->course;
    }
}

final class VgpcLearningProgressFixture
{
    public function __construct(private mixed $summary)
    {
    }

    public function get_summary(string $scope = 'all'): mixed
    {
        return $scope === 'all' ? $this->summary : null;
    }
}

final class VgpcLearningProviderFixture
{
    /** @param mixed $courses */
    public function __construct(
        private mixed $courses,
        private array $progress = [],
        private array $certificates = [],
        private array $startable = [],
    ) {
    }

    /** @var array<string, mixed> */
    public array $course_query = [];

    public int $enrolment_checks = 0;

    public function user_courses(int $user_id, array $query = []): mixed
    {
        $this->course_query = ['user_id' => $user_id, 'query' => $query];

        return $this->courses;
    }

    public function is_enrolled(int $course_id, int $user_id): bool
    {
        ++$this->enrolment_checks;

        return $user_id === 42 && $course_id !== 999;
    }

    public function can_start_course(int $course_id, int $user_id): bool
    {
        return $user_id === 42 && ($this->startable[$course_id] ?? true);
    }

    public function course_progress(int $course_id, int $user_id): mixed
    {
        return $this->progress[$course_id] ?? null;
    }

    public function certificate_url(int $course_id, int $user_id): string
    {
        return (string) ($this->certificates[$course_id] ?? '');
    }
}

final class VgpcLearningUserFirstProviderFixture
{
    public array $access_arguments = [];

    public array $progress_arguments = [];

    public function __construct(private object $course)
    {
    }

    public function user_courses(int $user_id, array $query = []): array
    {
        return [new VgpcLearningUserCourseFixture(412, $user_id, 'enrolled', $this->course)];
    }

    public function is_enrolled(int $user_id, int $course_id): bool
    {
        $this->access_arguments = [$user_id, $course_id];

        return $user_id === 42 && $course_id === 412;
    }

    public function course_progress(int $user_id, int $course_id): mixed
    {
        $this->progress_arguments = [$user_id, $course_id];

        return new VgpcLearningProgressFixture(['completed' => 1, 'total' => 2]);
    }
}

final class VgpcLearningAccessResultProviderFixture
{
    public function __construct(
        private mixed $access,
        private object $course,
        private int $course_id,
    ) {
    }

    public function user_courses(int $user_id, array $query = []): array
    {
        return [new VgpcLearningUserCourseFixture($this->course_id, $user_id, 'enrolled', $this->course)];
    }

    public function is_enrolled(int $course_id, int $user_id): mixed
    {
        return $this->access;
    }
}

final class VgpcLearningMissingAccessProviderFixture
{
    public function __construct(private object $course)
    {
    }

    public function user_courses(int $user_id, array $query = []): array
    {
        return [new VgpcLearningUserCourseFixture(410, $user_id, 'enrolled', $this->course)];
    }
}

final class VgpcNativeMasteriyoUserCourseQueryFixture
{
    /** @var array<string, mixed> */
    public static array $query_args = [];

    /** @var array<int, mixed> */
    public static array $courses = [];
    public static array $active_ids = [410];
    public static bool $can_start = true;
    public static array $start_arguments = [];

    /** @param array<string, mixed> $query_args */
    public function __construct(array $query_args = [])
    {
        self::$query_args = $query_args;
    }

    /** @return array<int, mixed> */
    public function get_user_courses(): array
    {
        return self::$courses;
    }
}

if (! function_exists('vgpc_register_native_masteriyo_fixtures')) {
    function vgpc_register_native_masteriyo_fixtures(): void
    {
        if (! class_exists('Masteriyo\\Query\\UserCourseQuery')) {
            class_alias(VgpcNativeMasteriyoUserCourseQueryFixture::class, 'Masteriyo\\Query\\UserCourseQuery');
        }

        if (! function_exists('masteriyo_get_user_active_enrolled_course_ids')) {
            function masteriyo_get_user_active_enrolled_course_ids(int $user): array
            {
                return $user === 42 ? VgpcNativeMasteriyoUserCourseQueryFixture::$active_ids : [];
            }
        }

        if (! function_exists('masteriyo_can_start_course')) {
            function masteriyo_can_start_course($course, $user): bool
            {
                VgpcNativeMasteriyoUserCourseQueryFixture::$start_arguments = [$course, $user];
                return VgpcNativeMasteriyoUserCourseQueryFixture::$can_start;
            }
        }

        if (! function_exists('masteriyo_is_user_enrolled_in_course')) {
            eval(<<<'PHP'
function masteriyo_is_user_enrolled_in_course($course_id, $user_id): bool
{
    return (int) $course_id === 410 && (int) $user_id === 42;
}
PHP);
        }
    }
}

if (! class_exists('WP_Error')) {
    class WP_Error
    {
        public function __construct(public string $code = '')
        {
        }
    }
}

final class VgpcThrowingLearningProviderFixture
{
    public function user_courses(int $user_id, array $query = []): array
    {
        throw new RuntimeException('Masteriyo unavailable.');
    }
}

final class LearningServiceTest
{
    public function test_native_masteriyo_below_the_security_minimum_fails_closed(): void
    {
        $card = (new LearningService(null, static fn (): string => '3.4.1'))->card(42);

        assert_same('unavailable', $card['availability']);
        assert_same([], $card['items']);
    }

    public function test_returns_owned_courses_with_progress_next_lesson_and_certificate(): void
    {
        assert_true(class_exists(LearningService::class));

        $first_course = new VgpcLearningCourseFixture(301, 'Selfsorg', '/kursus/selfsorg/');
        $second_course = new VgpcLearningCourseFixture(302, 'Werk en geld', '/kursus/werk-en-geld/');
        $other_course = new VgpcLearningCourseFixture(303, 'Ander kursus', '/kursus/ander/');
        $provider = new VgpcLearningProviderFixture(
            [
                new VgpcLearningUserCourseFixture(301, 42, 'enrolled', $first_course),
                new VgpcLearningUserCourseFixture(302, 42, 'completed', $second_course),
                new VgpcLearningUserCourseFixture(303, 99, 'enrolled', $other_course),
            ],
            [
                301 => new VgpcLearningProgressFixture([
                    'completed' => 2,
                    'total'     => 4,
                    'next_lesson' => [
                        'title' => 'Les 3',
                        'url'   => '/les/3/',
                    ],
                ]),
                302 => new VgpcLearningProgressFixture(['completed' => 4, 'total' => 4]),
            ],
            [302 => '/sertifikate/302/']
        );

        $card = (new LearningService($provider))->card(42);

        assert_same('learning', $card['key']);
        assert_same(AfrikaansLabels::LEARNING, $card['label']);
        assert_same('available', $card['availability']);
        assert_same(
            ['user_id' => 42, 'query' => ['status' => 'any', 'per_page' => -1]],
            $provider->course_query
        );
        assert_same(2, count($card['items']));
        assert_same('Selfsorg', $card['items'][0]['title']);
        assert_same('/kursus/selfsorg/', $card['items'][0]['course_url']);
        assert_same('enrolled', $card['items'][0]['enrollment_state']);
        assert_same(50, $card['items'][0]['completion_percentage']);
        assert_same('Les 3', $card['items'][0]['next_lesson']);
        assert_same('', $card['items'][0]['certificate_url']);
        assert_same('/sertifikate/302/', $card['items'][1]['certificate_url']);
        assert_same(100, $card['items'][1]['completion_percentage']);
        assert_same('', $card['items'][1]['next_lesson']);
        assert_true($provider->enrolment_checks >= 2);
    }

    public function test_missing_progress_is_empty_and_does_not_become_hundred_percent(): void
    {
        $course = new VgpcLearningCourseFixture(304, 'Leë vordering', '/kursus/leë-vordering/');
        $provider = new VgpcLearningProviderFixture([
            new VgpcLearningUserCourseFixture(304, 42, 'enrolled', $course),
        ]);

        $card = (new LearningService($provider))->card(42);

        assert_same('', $card['items'][0]['completion_percentage']);
        assert_same('', $card['items'][0]['completion_label']);
        assert_same('', $card['items'][0]['next_lesson']);
        assert_same('', $card['items'][0]['certificate_url']);
    }

    public function test_boolean_false_progress_keeps_an_accessible_course_available(): void
    {
        $course = new VgpcLearningCourseFixture(305, 'Nog geen vordering', '/kursus/nog-geen-vordering/');
        $provider = new VgpcLearningProviderFixture(
            [new VgpcLearningUserCourseFixture(305, 42, 'enrolled', $course)],
            [305 => false]
        );

        $card = (new LearningService($provider))->card(42);

        assert_same('available', $card['availability']);
        assert_same('populated', $card['content_state']);
        assert_same(1, count($card['items']));
        assert_same('', $card['items'][0]['completion_percentage']);
        assert_same('', $card['items'][0]['completion_label']);
        assert_same('', $card['items'][0]['certificate_url']);
        assert_false(array_key_exists('certificate', $card['items'][0]['actions']));
    }

    public function test_non_empty_malformed_progress_still_fails_closed(): void
    {
        $course = new VgpcLearningCourseFixture(306, 'Onbekende vordering', '/kursus/onbekende-vordering/');
        $provider = new VgpcLearningProviderFixture(
            [new VgpcLearningUserCourseFixture(306, 42, 'enrolled', $course)],
            [306 => 'nie geldige vordering nie']
        );

        $card = (new LearningService($provider))->card(42);

        assert_same('unavailable', $card['availability']);
        assert_same([], $card['items']);
    }

    public function test_null_provider_access_result_is_denied(): void
    {
        $course = new VgpcLearningCourseFixture(308, 'Onbekende toegang', '/kursus/onbekende-toegang/');
        $provider = new VgpcLearningAccessResultProviderFixture(null, $course, 308);

        $card = (new LearningService($provider))->card(42);

        assert_same('available', $card['availability']);
        assert_same([], $card['items']);
    }

    public function test_wp_error_provider_access_result_is_denied(): void
    {
        $course = new VgpcLearningCourseFixture(309, 'Foutiewe toegang', '/kursus/foutiewe-toegang/');
        $provider = new VgpcLearningAccessResultProviderFixture(new WP_Error('denied'), $course, 309);

        $card = (new LearningService($provider))->card(42);

        assert_same('available', $card['availability']);
        assert_same([], $card['items']);
    }

    public function test_missing_access_provider_is_unavailable(): void
    {
        $course = new VgpcLearningCourseFixture(410, 'Geen toegangskontrole', '/kursus/geen-toegangskontrole/');
        $provider = new VgpcLearningMissingAccessProviderFixture($course);

        $card = (new LearningService($provider))->card(42);

        assert_same('unavailable', $card['availability']);
        assert_same([], $card['items']);
    }

    public function test_empty_access_returns_afrikaans_empty_card(): void
    {
        $provider = new VgpcLearningProviderFixture([]);

        $card = (new LearningService($provider))->card(42);

        assert_same(AfrikaansLabels::LEARNING, $card['label']);
        assert_same('available', $card['availability']);
        assert_same('Geen kursusse met toegang nie.', $card['summary']);
        assert_same([], $card['items']);
    }

    public function test_provider_throwing_returns_unavailable_card(): void
    {
        $card = (new LearningService(new VgpcThrowingLearningProviderFixture()))->card(42);

        assert_same('unavailable', $card['availability']);
        assert_same([], $card['items']);
        assert_same([], $card['actions']);
    }

    public function test_requested_or_authenticated_user_mismatch_does_not_query_masteriyo(): void
    {
        $provider = new VgpcLearningProviderFixture([]);

        $card = (new LearningService($provider))->card(99);

        assert_same('unavailable', $card['availability']);
        assert_same([], $provider->course_query);

        vgpc_set_current_user_id(0);
        try {
            $card = (new LearningService($provider))->card(42);
        } finally {
            vgpc_set_current_user_id(42);
        }

        assert_same('unavailable', $card['availability']);
        assert_same([], $provider->course_query);
    }

    public function test_malformed_course_result_is_unavailable(): void
    {
        $provider = new VgpcLearningProviderFixture([new stdClass()]);

        $card = (new LearningService($provider))->card(42);

        assert_same('unavailable', $card['availability']);
        assert_same([], $card['items']);
    }

    public function test_external_course_and_certificate_urls_are_not_exposed(): void
    {
        $course = new VgpcLearningCourseFixture(305, 'Onveilige skakel', 'https://ander.example/kursus/');
        $provider = new VgpcLearningProviderFixture(
            [new VgpcLearningUserCourseFixture(305, 42, 'completed', $course)],
            [305 => new VgpcLearningProgressFixture(['completed' => 1, 'total' => 1])],
            [305 => 'https://ander.example/certifikaat/']
        );

        $card = (new LearningService($provider))->card(42);

        assert_same('', $card['items'][0]['course_url']);
        assert_same('', $card['items'][0]['certificate_url']);
        assert_same([], $card['items'][0]['actions']);
    }

    public function test_native_course_progress_summary_uses_nested_total_counts_for_completion(): void
    {
        $course = new VgpcLearningCourseFixture(306, 'Voltooide vordering', '/kursus/voltooide-vordering/');
        $provider = new VgpcLearningProviderFixture(
            [new VgpcLearningUserCourseFixture(306, 42, 'enrolled', $course)],
            [306 => new VgpcLearningProgressFixture([
                'total' => [
                    'completed' => 4,
                    'total'     => 4,
                ],
            ])],
            [306 => '/sertifikate/306/']
        );

        $card = (new LearningService($provider))->card(42);

        assert_same(100, $card['items'][0]['completion_percentage']);
        assert_same('/sertifikate/306/', $card['items'][0]['certificate_url']);
    }

    public function test_incomplete_course_uses_native_continue_course_url(): void
    {
        $course = new VgpcLearningContinuingCourseFixture(
            307,
            'Gaan voort',
            '/kursus/gaan-voort/',
            '/kursus/gaan-voort/les/2/'
        );
        $provider = new VgpcLearningProviderFixture(
            [new VgpcLearningUserCourseFixture(307, 42, 'enrolled', $course)],
            [307 => new VgpcLearningProgressFixture([
                'total' => [
                    'completed' => 1,
                    'total'     => 2,
                ],
            ])]
        );

        $card = (new LearningService($provider))->card(42);

        assert_same('/kursus/gaan-voort/les/2/', $card['items'][0]['next_lesson_url']);
        assert_same('/kursus/gaan-voort/les/2/', $card['items'][0]['actions']['next-lesson']['url']);
        assert_same(1, $course->continue_calls);
    }

    public function test_native_course_query_requests_all_owned_courses(): void
    {
        $course = new VgpcLearningCourseFixture(410, 'Alle kursusse', '/kursus/alle-kursusse/');
        VgpcNativeMasteriyoUserCourseQueryFixture::$courses = [
            new VgpcLearningUserCourseFixture(410, 42, 'enrolled', $course),
        ];
        vgpc_register_native_masteriyo_fixtures();

        $card = (new LearningService())->card(42);

        assert_same(
            ['user_id' => 42, 'status' => 'any', 'per_page' => -1],
            VgpcNativeMasteriyoUserCourseQueryFixture::$query_args
        );
        assert_same('available', $card['availability']);
        assert_same('410', $card['items'][0]['course_id']);
    }

    public function test_native_denial_hides_learning_actions_and_retains_public_course(): void
    {
        vgpc_register_native_masteriyo_fixtures();
        $course = new VgpcLearningCourseFixture(410, 'Kursus', '/course/');
        VgpcNativeMasteriyoUserCourseQueryFixture::$active_ids = [410];
        VgpcNativeMasteriyoUserCourseQueryFixture::$courses = [
            new VgpcLearningUserCourseFixture(410, 42, 'active', $course),
            new VgpcLearningUserCourseFixture(410, 99, 'active', $course),
        ];
        $service = new LearningService();
        VgpcNativeMasteriyoUserCourseQueryFixture::$can_start = false;
        $card = $service->card(42);
        assert_same(1, count($card['items']));
        $item = $card['items'][0];
        assert_same([410, 42], VgpcNativeMasteriyoUserCourseQueryFixture::$start_arguments);
        assert_same('/course/', $item['course_url']);
        assert_same('', $item['next_lesson_url']);
        assert_false(isset($item['actions']['open']));
        assert_false(isset($item['actions']['next-lesson']));
        VgpcNativeMasteriyoUserCourseQueryFixture::$can_start = true;
        assert_true(isset($service->card(42)['items'][0]['actions']['open']));
    }

    public function test_second_authenticated_account_has_its_own_permission(): void
    {
        $course = new VgpcLearningCourseFixture(301, 'Kursus', '/course/');
        $provider = new class($course) {
            public function __construct(private object $course) {}
            public function user_courses(int $user_id): array
            {
                return [new VgpcLearningUserCourseFixture(301, $user_id, 'active', $this->course)];
            }
            public function is_enrolled(int $course_id, int $user_id): bool { return true; }
            public function can_start_course(int $course_id, int $user_id): bool { return $user_id === 42; }
            public function course_progress(int $course_id, int $user_id): array
            {
                return ['percentage' => 50, 'next_lesson_url' => '/lesson/'];
            }
        };
        $service = new LearningService($provider);
        try {
            vgpc_set_current_user_id(42);
            assert_true(isset($service->card(42)['items'][0]['actions']['next-lesson']));
            vgpc_set_current_user_id(99);
            $item = $service->card(99)['items'][0];
            assert_same(50, $item['completion_percentage']);
            assert_same('', $item['next_lesson_url']);
            assert_false(isset($item['actions']['next-lesson']));
            assert_false(isset($item['actions']['open']));
        } finally {
            vgpc_set_current_user_id(42);
        }
    }

    public function test_denied_completed_course_keeps_independent_certificate(): void
    {
        $course = new VgpcLearningCourseFixture(301, 'Kursus', '/course/');
        $provider = new VgpcLearningProviderFixture(
            [new VgpcLearningUserCourseFixture(301, 42, 'active', $course)],
            [301 => new VgpcLearningProgressFixture(['completed' => 1, 'total' => 1, 'next_lesson_url' => '/lesson/'])],
            [301 => '/certificate/'],
            [301 => false]
        );
        $item = (new LearningService($provider))->card(42)['items'][0];
        assert_same(100, $item['completion_percentage']);
        assert_same('/certificate/', $item['actions']['certificate']['url']);
        assert_false(isset($item['actions']['open']));
        assert_false(isset($item['actions']['next-lesson']));
        assert_same('', $item['next_lesson_url']);
    }

    public function test_native_access_is_rechecked_after_withdrawal_and_restoration(): void
    {
        vgpc_register_native_masteriyo_fixtures();
        $course = new VgpcLearningCourseFixture(410, 'Kursus', '/kursus/voorbeeld/');
        $service = new LearningService();
        foreach (['active', 'inactive', 'active'] as $state) {
            VgpcNativeMasteriyoUserCourseQueryFixture::$courses = [
                new VgpcLearningUserCourseFixture(410, 42, $state, $course),
                new VgpcLearningUserCourseFixture(410, 99, 'active', $course),
            ];
            VgpcNativeMasteriyoUserCourseQueryFixture::$active_ids = $state === 'active' ? [410] : [];
            $card = $service->card(42);
            assert_same($state === 'active' ? ['410'] : [], array_column($card['items'], 'course_id'));
            assert_same($state === 'active' ? '1 kursus' : 'Geen kursusse met toegang nie.', $card['summary']);
        }
    }

    public function test_provider_user_first_course_methods_keep_user_and_course_order(): void
    {
        $course = new VgpcLearningCourseFixture(412, 'Gebruiker eerste', '/kursus/gebruiker-eerste/');
        $provider = new VgpcLearningUserFirstProviderFixture($course);

        $card = (new LearningService($provider))->card(42);

        assert_same('available', $card['availability']);
        assert_same([42, 412], $provider->access_arguments);
        assert_same([42, 412], $provider->progress_arguments);
        assert_same(50, $card['items'][0]['completion_percentage']);
    }

    public function test_native_certificate_requires_enabled_completed_course_and_template(): void
    {
        vgpc_register_native_masteriyo_fixtures();
        if (! function_exists('masteriyo_get_course_progress_by_user_and_course')) {
            function masteriyo_get_course_progress_by_user_and_course($user, $course)
            {
                return new VgpcLearningProgressFixture(['total' => ['completed' => LearningServiceTest::$done, 'total' => 200]]);
            }
            function masteriyo_is_certificate_enabled_for_course($course): bool
            {
                return LearningServiceTest::$enabled;
            }
            function masteriyo_get_course_certificate_id($course): int
            {
                return LearningServiceTest::$template;
            }
            function masteriyo_user_has_completed_course($course, $user): bool
            {
                return $course === 410 && $user === 42 && LearningServiceTest::$completed;
            }
            function masteriyo_generate_certificate_download_url($course): string
            {
                return '/certificate/' . $course;
            }
        }

        $course = new VgpcLearningContinuingCourseFixture(410, 'Kursus', '/course/', '/resume/');
        VgpcNativeMasteriyoUserCourseQueryFixture::$courses = [
            new VgpcLearningUserCourseFixture(410, 42, 'enrolled', $course),
        ];
        $service = new LearningService(null, static fn() => '3.5.2');
        $item = $service->card(42)['items'][0];
        assert_same(99, $item['completion_percentage']);
        assert_same('/resume/', $item['next_lesson_url']);
        assert_same('', $item['certificate_url']);

        self::$done = 200;
        foreach ([
            [true, 17, false, ''],
            [false, 17, true, ''],
            [true, 0, true, ''],
            [true, 17, true, '/certificate/410'],
        ] as [self::$enabled, self::$template, self::$completed, $expected]) {
            assert_same($expected, $service->card(42)['items'][0]['certificate_url']);
        }
    }

    public static int $done = 199;
    public static bool $enabled = true;
    public static int $template = 17;
    public static bool $completed = false;
}
