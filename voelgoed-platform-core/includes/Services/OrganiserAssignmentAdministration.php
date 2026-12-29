<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Services;

use Closure;
use RuntimeException;
use Throwable;

/** Unwired administration and coordinated report factory. No capabilities are provisioned here. */
final class OrganiserAssignmentAdministration
{
    private const LOCK_UNAVAILABLE = 101;
    private const LOCK_LOST = 102;
    private const SUFFIX = 'vg_event_report_assignments';
    private ?int $writing_target = null;

    /** @param list<int> $administrators Explicit operator-approved WordPress user IDs. */
    private function __construct(
        private readonly OrganiserAuditJournal $journal,
        private readonly string $key,
        private readonly string $lock_scope,
        private readonly string $database,
        private readonly array $administrators,
    ) {
    }

    public static function for_wordpress(string $directory, string $site, array $administrators): self
    {
        global $wpdb;
        $database = $wpdb->get_var('SELECT DATABASE()');
        $document_root = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $upload_root = wp_get_upload_dir()['basedir'] ?? '';
        $prefix = $wpdb->get_blog_prefix();
        if (! is_string($database) || $database === '' || $document_root === '' || $upload_root === ''
            || preg_match('/^[a-f0-9]{32}$/D', $site) !== 1 || ! array_is_list($administrators) || $administrators === []
            || self::scope($administrators) === null) {
            throw new RuntimeException('Assignment configuration unavailable.');
        }
        $lock_scope = hash('sha256', serialize([$database, $prefix, get_current_blog_id()]));
        $journal = new OrganiserAuditJournal(
            rtrim($directory, '/') . '/organiser-' . $site . '.jsonl',
            $site,
            [$document_root, dirname(rtrim(ABSPATH, '/')), WP_CONTENT_DIR, $upload_root, __DIR__],
        );
        $service = new self($journal, $prefix . self::SUFFIX, $lock_scope, $database, $administrators);
        // No REST registration. Reject generic metadata capability checks for this key.
        add_filter('auth_user_meta_' . $service->key, static fn (): bool => false, PHP_INT_MAX);
        foreach (['add', 'update', 'delete'] as $verb) {
            add_filter($verb . '_user_metadata', $service->protect_metadata(...), PHP_INT_MAX, 3);
        }
        return $service;
    }

    public function protect_metadata(mixed $decision, int $target, string $key): mixed
    {
        return $key === $this->key && $this->writing_target !== $target ? false : $decision;
    }

    private function attempt(string $action, int $target, array $requested, string $outcome, ?Closure $append = null): string
    {
        try {
            $actor = get_current_user_id();
            $record = ['operation' => bin2hex(random_bytes(16)), 'actor' => $actor > 0 ? $actor : null,
                'target' => $target > 0 ? $target : null, 'action' => $action, 'phase' => 'attempt',
                'outcome' => $outcome, 'requested' => self::scope($requested) ?? []];
            if ($append === null) {
                // Denials outside the target lock use only the journal lock and cannot change pending state.
                $this->journal->locked(static fn (array $pending, Closure $write) => $write($record));
            } else {
                $append($record);
            }
            return $outcome;
        } catch (Throwable) {
            return 'attempt_audit_unavailable';
        }
    }

    /** Replace the complete scope. [] means revoke, including removal of the metadata row. */
    public function replace(int $target, array $expected, array $requested): string
    {
        if (! $this->administrator()) {
            return $this->attempt('replace_assignment', $target, [], 'unauthorized');
        }
        if ($target <= 0 || get_userdata($target) === false) {
            return $this->attempt('replace_assignment', $target, [], 'invalid_target');
        }
        if (! $this->authorized($target)) {
            return $this->attempt('replace_assignment', $target, [], 'unauthorized');
        }
        $expected = self::scope($expected);
        $requested = self::scope($requested);
        if ($expected === null || $requested === null) {
            return $this->attempt('replace_assignment', $target, [], 'invalid_scope');
        }

        try {
            return $this->coordinated($target, function (array $pending, Closure $append, Closure $assert_lock) use ($target, $expected, $requested): string {
                if (! $this->authorized($target)) {
                    return $this->attempt('replace_assignment', $target, [], 'unauthorized', $append);
                }
                if ($requested !== [] && ! user_can($target, OrganiserReportAccess::CAPABILITY)) {
                    return $this->attempt('replace_assignment', $target, $requested, 'invalid_target', $append);
                }
                if (isset($pending[$target])) {
                    return $this->attempt('replace_assignment', $target, $requested, 'reconciliation_required', $append);
                }
                foreach ($requested as $event) {
                    if (get_post_type($event) !== 'tc_events' || get_post_status($event) !== 'publish') {
                        return $this->attempt('replace_assignment', $target, [], 'invalid_event', $append);
                    }
                }
                $prior = $this->current($target);
                if ($prior === null) {
                    return $this->attempt('replace_assignment', $target, $requested, 'invalid_assignment', $append);
                }
                if ($prior !== $expected) {
                    return $this->attempt('replace_assignment', $target, $requested, 'stale_assignment', $append);
                }
                if ($prior === $requested) {
                    return $this->attempt('replace_assignment', $target, $requested, 'unchanged', $append);
                }

                $record = ['operation' => bin2hex(random_bytes(16)), 'actor' => get_current_user_id(),
                    'target' => $target, 'action' => 'replace_assignment', 'prior' => $prior, 'intended' => $requested];
                $assert_lock();
                try {
                    $append($record + ['phase' => 'intent', 'outcome' => 'pending']);
                } catch (Throwable) {
                    return 'intent_write_failed';
                }
                try {
                    $assert_lock();
                    $this->writing_target = $target;
                    try {
                        if ($requested === []) {
                            delete_user_meta($target, $this->key);
                        } elseif ($prior === []) {
                            add_user_meta($target, $this->key, $requested, true);
                        } else {
                            update_user_meta($target, $this->key, $requested);
                        }
                    } finally {
                        $this->writing_target = null;
                    }

                    $actual = $this->current($target);
                    $assert_lock();
                    $outcome = match ($actual) {
                        $requested => 'applied',
                        $prior => 'not_applied',
                        default => 'reconciliation_required',
                    };
                    if ($outcome === 'reconciliation_required') {
                        return $this->attempt('replace_assignment', $target, $requested, $outcome, $append);
                    } else {
                        try {
                            $append($record + ['phase' => 'outcome', 'outcome' => $outcome, 'actual' => $actual]);
                        } catch (Throwable) {
                            return 'outcome_write_failed';
                        }
                    }
                    return $outcome;
                } catch (Throwable $error) {
                    $outcome = $error->getCode() === self::LOCK_LOST
                        ? 'lock_lost_reconciliation_required'
                        : 'reconciliation_required';
                    $this->attempt('replace_assignment', $target, $requested, $outcome, $append);
                    return $outcome;
                }
            });
        } catch (Throwable $error) {
            return match ($error->getCode()) {
                self::LOCK_UNAVAILABLE => 'lock_unavailable',
                self::LOCK_LOST => 'lock_lost',
                default => 'journal_or_state_unavailable',
            };
        }
    }

    public function reconcile(int $target): string
    {
        if (! $this->authorized($target)) {
            return $this->attempt('reconcile_assignment', $target, [], 'unauthorized');
        }
        try {
            return $this->coordinated($target, function (array $pending, Closure $append, Closure $assert_lock) use ($target): string {
                if (! $this->authorized($target)) {
                    return $this->attempt('reconcile_assignment', $target, [], 'unauthorized', $append);
                }
                $intent = $pending[$target] ?? null;
                if ($intent === null) {
                    return $this->attempt('reconcile_assignment', $target, [], 'nothing_pending', $append);
                }
                $actual = $this->current($target);
                $outcome = match ($actual) {
                    $intent['prior'] => 'current_prior',
                    $intent['intended'] => 'current_intended',
                    default => 'reconciliation_required',
                };
                $assert_lock();
                if ($outcome === 'reconciliation_required') {
                    return $this->attempt('reconcile_assignment', $target, [], $outcome, $append);
                }
                $append([
                    'operation' => $intent['operation'], 'actor' => get_current_user_id(), 'target' => $target,
                    'action' => 'reconcile_assignment', 'phase' => 'recovery', 'outcome' => $outcome,
                    'prior' => $intent['prior'], 'intended' => $intent['intended'], 'actual' => $actual,
                ]);
                return $outcome;
            });
        } catch (Throwable) {
            return 'reconciliation_required';
        }
    }

    /**
     * Register only after the site has provisioned the journal and a trusted
     * event-scoped reader. No anonymous action or generic report dispatcher.
     */
    public function register_attendance_action(Closure $reader): void
    {
        add_action('wp_ajax_vg_organiser_attendance', function () use ($reader): void {
            nocache_headers();
            $event = $_GET['event'] ?? null;
            $nonce = $_GET['_ajax_nonce'] ?? null;
            $valid = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
                && is_string($event) && is_string($nonce)
                && wp_verify_nonce($nonce, 'vg_organiser_attendance_' . $event);
            $report = $this->report($valid ? OrganiserReportAccess::READ_REPORT : 'unsupported', $event, $reader);
            wp_send_json($report, $report === null ? 403 : 200);
        });
    }

    public function report(string $operation, mixed $event, Closure $reader): ?array
    {
        $actor = get_current_user_id();
        if ($actor <= 0) {
            return null;
        }
        try {
            return $this->coordinated($actor, function (array $pending, Closure $append, Closure $assert_lock) use ($actor, $operation, $event, $reader): ?array {
                $access = OrganiserReportAccess::for_wordpress(
                    $reader,
                    static function (array $record) use ($append, $assert_lock): void {
                        $assert_lock();
                        $append($record + ['operation' => bin2hex(random_bytes(16)), 'phase' => 'report']);
                    },
                    fn (): bool => ! isset($pending[$actor]) && $this->current($actor) !== null,
                );
                return $access->read($operation, $event);
            });
        } catch (Throwable) {
            return null;
        }
    }

    private function administrator(): bool
    {
        $actor = get_current_user_id();
        return $actor > 0 && in_array($actor, $this->administrators, true) && current_user_can('manage_options');
    }

    private function authorized(int $target): bool
    {
        return $target > 0 && get_current_user_id() !== $target && $this->administrator()
            && current_user_can('edit_user', $target) && get_userdata($target) !== false;
    }

    private function current(int $target): ?array
    {
        global $wpdb;
        wp_cache_delete($target, 'user_meta');
        $rows = get_user_meta($target, $this->key, false);
        if (! empty($wpdb->last_error)) {
            throw new RuntimeException('Assignment storage read failed.');
        }
        if ($rows === []) {
            return [];
        }
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) !== 1 || ! is_array($rows[0]) || $rows[0] === []) {
            return null;
        }
        return self::scope($rows[0]);
    }

    private static function scope(array $events): ?array
    {
        if (! array_is_list($events) || count($events) > 512) {
            return null;
        }
        $seen = [];
        foreach ($events as $event) {
            if (! is_int($event) || $event <= 0 || isset($seen[$event])) {
                return null;
            }
            $seen[$event] = true;
        }
        sort($events, SORT_NUMERIC);
        return $events;
    }

    private function coordinated(int $target, Closure $operation): mixed
    {
        global $wpdb;
        if ($this->key !== $wpdb->get_blog_prefix() . self::SUFFIX || $wpdb->get_var('SELECT DATABASE()') !== $this->database) {
            throw new RuntimeException('Assignment site changed.');
        }
        $name = hash('sha256', $this->lock_scope . ':' . $target);
        $connection = (string) $wpdb->get_var('SELECT CONNECTION_ID()');
        if ($connection === '' || (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, 2)) !== '1') {
            throw new RuntimeException('Assignment lock unavailable.', self::LOCK_UNAVAILABLE);
        }
        $assert_lock = static function () use ($wpdb, $name, $connection): void {
            $owner = $wpdb->get_var($wpdb->prepare('SELECT IF(IS_USED_LOCK(%s) = CONNECTION_ID(), CONNECTION_ID(), NULL)', $name));
            if ((string) $owner !== $connection) {
                throw new RuntimeException('Assignment lock lost.', self::LOCK_LOST);
            }
        };

        try {
            return $this->journal->locked(static function (array $pending, Closure $append) use ($assert_lock, $operation): mixed {
                $assert_lock();
                return $operation($pending, $append, $assert_lock);
            });
        } finally {
            try {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
            } catch (Throwable) {
                // Connection-scoped lock expires when the database connection closes.
            }
        }
    }
}
