<?php
declare(strict_types=1);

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

        assert_same(null, $access->read('GET', 31));
        $actor = 1;
        assert_same(null, $access->read('GET', 31));
        $has_cap = true;
        foreach ([['GET', 47], ['GET', '31x'], ['GET', '-31'], ['GET', 99], ['POST', 31], ['EXPORT', 31], ['REFUND', 31]] as [$method, $event]) {
            assert_same(null, $access->read($method, $event));
        }
        assert_same([], $reads);
        $assignment[0] = ['31', 31];
        assert_same(null, $access->read('GET', 31));
        $assignment[0] = [31];
        assert_same(['attendance_count' => 6], $access->read('GET', '31'));
        assert_same(['attendance_count' => 6], $access->read('GET', 31));
        unset($assignment[0]);
        assert_same(null, $access->read('GET', 31));
        $assignment[0] = [];
        assert_same(null, $access->read('GET', 31));
        $actor = 2;
        assert_same(null, $access->read('GET', 31));
        assert_same(['attendance_count' => 9], $access->read('GET', 47));
        assert_same([31, 31, 47], $reads);
        assert_same(16, count($audit));
        assert_same('allowed', $audit[array_key_last($audit)]['outcome']);
        assert_same(2, $audit[array_key_last($audit)]['actor']);
    }
}
