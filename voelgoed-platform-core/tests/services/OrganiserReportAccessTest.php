<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Services {
    function get_current_user_id(): int {
        return $GLOBALS['organiser_wp_fixture']['actor'];
    }
    function current_user_can(string $capability): bool {
        $GLOBALS['organiser_wp_fixture']['cap_checked'] = $capability;
        return in_array($capability, $GLOBALS['organiser_wp_fixture']['caps'], true);
    }
    function get_user_meta(int $actor, string $key, bool $single = false): mixed {
        $GLOBALS['organiser_wp_fixture']['meta_read'] = [$actor, $key, $single];
        $rows = $GLOBALS['organiser_wp_fixture']['cached_rows'] ?? $GLOBALS['organiser_wp_fixture']['rows'];
        return $single ? ($rows[0] ?? '') : $rows;
    }
    function get_post_type(int $event): string|false {
        $GLOBALS['organiser_wp_fixture']['event_checked'] = $event;
        return $GLOBALS['organiser_wp_fixture']['posts'][$event][0] ?? false;
    }
    function get_post_status(int $event): string|false {
        return $GLOBALS['organiser_wp_fixture']['posts'][$event][1] ?? false;
    }
}
namespace {
use Voelgoed\PlatformCore\Services\OrganiserReportAccess;

require_once dirname(__DIR__, 2) . '/includes/Services/OrganiserReportAccess.php';

final class OrganiserReportAccessTest
{
    public function test_permission_precedes_reader_and_rechecks_assignment(): void
    {
        $assignment = [[31], [47]];
        $actor = 0;
        $has_cap = false;
        $reads = [];
        $audit = [];
        $cache = [];
        $access = new OrganiserReportAccess(
            static function () use (&$actor): int { return $actor; },
            static function () use (&$has_cap): bool { return $has_cap; },
            static function (int $id) use (&$assignment): mixed { return $assignment[$id - 1] ?? null; },
            static fn (int $event): bool => in_array($event, [31, 47], true),
            static function (int $event) use (&$reads, &$cache): array {
                $reads[] = $event;
                return $cache[$event] ??= ['attendance_count' => $event === 31 ? 6 : 9, 'customer' => 'private', 'attendee' => 'private'];
            },
            static function (array $entry) use (&$audit): void { $audit[] = $entry; },
        );

        assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
        $actor = 1;
        assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
        $has_cap = true;
        foreach ([[OrganiserReportAccess::READ_REPORT, 47], [OrganiserReportAccess::READ_REPORT, '31x'], [OrganiserReportAccess::READ_REPORT, '-31'], [OrganiserReportAccess::READ_REPORT, 99], ['GET', 31], ['POST', 31], ['check_in', 31], ['ticket_mutation', 31], ['EXPORT', 31], ['REFUND', 31]] as [$method, $event]) {
            assert_same(null, $access->read($method, $event));
        }
        assert_same([], $reads);
        $assignment[0] = ['31', 31];
        assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
        $assignment[0] = [31];
        assert_same(['attendance_count' => 6], $access->read(OrganiserReportAccess::READ_REPORT, '31'));
        assert_same(['attendance_count' => 6], $access->read(OrganiserReportAccess::READ_REPORT, 31));
        unset($assignment[0]);
        assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
        $assignment[0] = [];
        assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
        $actor = 2;
        assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
        assert_same(['attendance_count' => 9], $access->read(OrganiserReportAccess::READ_REPORT, 47));
        assert_same([31, 31, 47], $reads);
        assert_same(19, count($audit));
        assert_same('allowed', $audit[array_key_last($audit)]['outcome']);
        assert_same(2, $audit[array_key_last($audit)]['actor']);
    }

    public function test_wordpress_requires_one_valid_site_assignment_and_current_permission(): void
    {
        $previous = $GLOBALS['wpdb'] ?? null;
        $GLOBALS['wpdb'] = new class {
            public function get_blog_prefix(): string { return 'wp_12_'; }
        };
        $fixture = [
            'actor' => 17,
            'caps' => [OrganiserReportAccess::CAPABILITY],
            'rows' => [[31, 47, 55, 99]],
            'posts' => [31 => ['tc_events', 'publish'], 47 => ['tc_events', 'draft'], 55 => ['post', 'publish']],
        ];
        $GLOBALS['organiser_wp_fixture'] = &$fixture;
        $reads = [];
        $audit = [];
        try {
            $access = OrganiserReportAccess::for_wordpress(
                static function (int $event) use (&$reads): array { $reads[] = $event; return ['attendance_count' => 6]; },
                static function (array $entry) use (&$audit): void { $audit[] = $entry; },
                static fn (): bool => true,
            );
            assert_same(['attendance_count' => 6], $access->read(OrganiserReportAccess::READ_REPORT, 31));
            assert_same([17, 'wp_12_vg_event_report_assignments', false], $fixture['meta_read']);
            assert_same('vg_read_assigned_event_reports', $fixture['cap_checked']);
            foreach ([47, 55, 99] as $event) {
                assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, $event));
                assert_same($event, $fixture['event_checked']);
            }
            foreach ([[], [[]], [[31], [31]], [[31], [47]], ['31'], [['31']], [[0]], [['event' => 31]]] as $rows) {
                $fixture['rows'] = $rows;
                assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
            }
            $fixture['rows'] = [[31]];
            foreach (['031', '+31', 31.0, true, [31], PHP_INT_MAX . '1'] as $invalid) {
                assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, $invalid));
            }
            $fixture['caps'] = [];
            assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
            assert_same([31], $reads);
            assert_same('denied', $audit[array_key_last($audit)]['outcome']);
        } finally {
            unset($GLOBALS['organiser_wp_fixture']);
            $GLOBALS['wpdb'] = $previous;
        }
    }

    public function test_invalid_reports_and_dependency_failures_return_no_data(): void
    {
        $audit = [];
        $phase = '';
        $reads = 0;
        $report = null;
        $sink_fails = false;
        $access = new OrganiserReportAccess(
            static fn (): int => 17,
            static fn (): bool => true,
            static function () use (&$phase): array {
                if ($phase === 'assignment') { throw new RuntimeException('private assignment error'); }
                return [31];
            },
            static function () use (&$phase): bool {
                if ($phase === 'event') { throw new RuntimeException('private event error'); }
                return true;
            },
            static function () use (&$phase, &$report, &$reads): mixed {
                ++$reads;
                if ($phase === 'reader') { throw new RuntimeException('private reader error'); }
                return $report;
            },
            static function (array $entry) use (&$audit, &$sink_fails): void {
                if ($sink_fails) { throw new RuntimeException('private audit error'); }
                $audit[] = $entry;
            },
        );
        foreach (['assignment', 'event', 'reader'] as $phase) {
            assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
            $entry = $audit[array_key_last($audit)];
            $time = $entry['time'];
            unset($entry['time']);
            assert_same([
                'actor' => 17, 'event' => 31, 'action' => OrganiserReportAccess::READ_REPORT,
                'scope' => OrganiserReportAccess::CAPABILITY, 'outcome' => 'dependency_failure',
            ], $entry);
            assert_same($time, gmdate('c', strtotime($time)));
        }
        assert_same(1, $reads);
        $phase = '';
        foreach ([false, [], ['attendance_count' => null], ['attendance_count' => -1], ['attendance_count' => '6']] as $report) {
            assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
            assert_same('invalid_report', $audit[array_key_last($audit)]['outcome']);
        }
        $sink_fails = true;
        $report = ['attendance_count' => 6];
        assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 31));
        assert_same(null, $access->read(OrganiserReportAccess::READ_REPORT, 47));
        assert_same(7, $reads);
        assert_same(8, count($audit));
    }
}
}
