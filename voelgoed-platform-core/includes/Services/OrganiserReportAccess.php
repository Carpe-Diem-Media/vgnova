<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Services;

use Closure;
use Throwable;

final class OrganiserReportAccess
{
    public const CAPABILITY = 'vg_read_assigned_event_reports';
    public const READ_REPORT = 'read_report';
    private const ASSIGNMENT_SUFFIX = 'vg_event_report_assignments';

    /**
     * The reader may consult its cache only after this boundary grants access.
     * The audit sink must be private and throw on failure.
     */
    public function __construct(
        private readonly Closure $actor,
        private readonly Closure $has_capability,
        private readonly Closure $assignments,
        private readonly Closure $event_exists,
        private readonly Closure $reader,
        private readonly Closure $audit,
    ) {
    }

    public static function for_wordpress(Closure $reader, Closure $audit, ?Closure $assignment_ready = null): self
    {
        return new self(
            static fn (): int => get_current_user_id(),
            static fn (): bool => current_user_can(self::CAPABILITY),
            static function (int $actor) use ($assignment_ready): mixed {
                if ($assignment_ready === null || ! $assignment_ready()) {
                    return null;
                }
                global $wpdb;
                $records = get_user_meta($actor, $wpdb->get_blog_prefix() . self::ASSIGNMENT_SUFFIX, false);
                return is_array($records) && array_is_list($records) && count($records) === 1
                    ? $records[0]
                    : null;
            },
            static fn (int $event): bool => get_post_type($event) === 'tc_events'
                && get_post_status($event) === 'publish',
            $reader,
            $audit,
        );
    }

    /** @return array{attendance_count: int}|null */
    public function read(string $operation, mixed $requested_event): ?array
    {
        $actor = null;
        $id = $this->event_id($requested_event);
        $is_read = $operation === self::READ_REPORT;
        $report = null;
        try {
            $actor = ($this->actor)();
            if ($actor <= 0 || ! $is_read || $id === null
                || ! ($this->has_capability)() || ! $this->assigned($actor, $id)
                || ! ($this->event_exists)($id)) {
                $outcome = 'denied';
            } else {
                $result = ($this->reader)($id);
                $attendance = is_array($result) ? ($result['attendance_count'] ?? null) : null;
                $outcome = 'invalid_report';
                if (is_int($attendance) && $attendance >= 0) {
                    $outcome = 'allowed';
                    $report = ['attendance_count' => $attendance];
                }
            }
        } catch (Throwable) {
            $outcome = 'dependency_failure';
        }

        try {
            $this->record($actor, $id, $is_read, $outcome);
        } catch (Throwable) {
            return null;
        }

        return $report;
    }

    private function assigned(int $actor, int $event): bool
    {
        $assignments = ($this->assignments)($actor);
        if (! is_array($assignments) || ! array_is_list($assignments)) {
            return false;
        }

        foreach ($assignments as $id) {
            if (! is_int($id) || $id <= 0) {
                return false;
            }
        }

        return in_array($event, $assignments, true);
    }

    private function event_id(mixed $value): ?int
    {
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1) {
            $integer = (int) $value;
            return (string) $integer === $value ? $integer : null;
        }

        return is_int($value) && $value > 0 ? $value : null;
    }

    private function record(?int $actor, ?int $event, bool $read, string $outcome): void
    {
        ($this->audit)([
            'actor' => $actor,
            'event' => $event,
            'action' => $read ? self::READ_REPORT : 'unsupported',
            'scope' => self::CAPABILITY,
            'outcome' => $outcome,
            'time' => gmdate('c'),
        ]);
    }
}
