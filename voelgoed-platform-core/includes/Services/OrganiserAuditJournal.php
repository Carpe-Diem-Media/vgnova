<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Services;

use Closure;
use RuntimeException;

/** A provisioned, site-specific file. Holding its lock serializes scanning and appends. */
final class OrganiserAuditJournal
{
    private const BYTE_LIMIT = 8 * 1024 * 1024;

    /** @param list<string> $excluded_roots Existing public and deployment roots. */
    public function __construct(
        private readonly string $path,
        private readonly string $site,
        private readonly array $excluded_roots,
    ) {
    }

    /** @param Closure(array<int,array>, Closure(array):void):mixed $operation */
    public function locked(Closure $operation): mixed
    {
        $this->validate_path();
        $entry = lstat($this->path);
        if (! $entry || ($entry['mode'] & 0177777) !== 0100600 || $entry['nlink'] !== 1) {
            throw new RuntimeException('Unsafe journal file.');
        }
        // No create/truncate mode: provisioning and directory durability are operator responsibilities.
        $file = @fopen($this->path, 'r+b');
        if ($file === false) {
            throw new RuntimeException('Journal unavailable.');
        }

        try {
            if (! flock($file, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Journal busy.');
            }
            $this->validate_handle($file);
            $pending = $this->scan($file);
            // An earlier worker may have died after fwrite but before fsync.
            // Acknowledge the complete visible prefix before trusting any outcome.
            if (! fsync($file)) {
                throw new RuntimeException('Journal sync failed.');
            }
            $append = function (array $record) use ($file): void {
                $this->validate_handle($file);
                $record += ['schema' => 1, 'site' => $this->site, 'time' => gmdate('c')];
                $line = json_encode($record, JSON_THROW_ON_ERROR) . "\n";
                if (strlen($line) > 65536 || fseek($file, 0, SEEK_END) !== 0 || ftell($file) + strlen($line) > self::BYTE_LIMIT
                    || fwrite($file, $line) !== strlen($line) || ! fflush($file) || ! fsync($file)) {
                    throw new RuntimeException('Journal append not acknowledged.');
                }
            };
            return $operation($pending, $append);
        } finally {
            fclose($file);
        }
    }

    private function validate_path(): void
    {
        clearstatcache(true);
        $directory = dirname($this->path);
        if ($this->site === '' || $this->excluded_roots === [] || realpath($this->path) !== $this->path
            || ! is_dir($directory) || (fileperms($directory) & 0777) !== 0700) {
            throw new RuntimeException('Unsafe journal path.');
        }
        foreach ($this->excluded_roots as $root) {
            $resolved = realpath($root);
            if ($resolved === false || str_starts_with($this->path, rtrim($resolved, '/') . '/')) {
                throw new RuntimeException('Journal root is not private.');
            }
        }
        for ($parent = $directory; $parent !== '/'; $parent = dirname($parent)) {
            $mode = fileperms($parent);
            if ($mode === false || (($mode & 0022) !== 0 && ($mode & 01000) === 0)) {
                throw new RuntimeException('Unsafe journal ancestor.');
            }
        }
    }

    private function validate_handle($file): void
    {
        $this->validate_path();
        $entry = lstat($this->path);
        $open = fstat($file);
        if (! $entry || ! $open || $entry['ino'] !== $open['ino'] || $entry['dev'] !== $open['dev']
            || ($open['mode'] & 0177777) !== 0100600 || $open['nlink'] !== 1
            || $open['uid'] !== fileowner(dirname($this->path))) {
            throw new RuntimeException('Unsafe journal file.');
        }
    }

    private function scan($file): array
    {
        if (fstat($file)['size'] > self::BYTE_LIMIT) {
            throw new RuntimeException('Journal size limit reached.');
        }
        $pending = [];
        $seen = [];
        while (($line = fgets($file, 65537)) !== false) {
            if (! str_ends_with($line, "\n")) {
                throw new RuntimeException('Interrupted journal record.');
            }

            $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $phase = $record['phase'] ?? null;
            $target = $record['target'] ?? null;
            $id = $record['operation'] ?? null;
            if (($record['schema'] ?? null) !== 1 || ($record['site'] ?? null) !== $this->site
                || ! is_string($id) || preg_match('/^[a-f0-9]{32}$/D', $id) !== 1) {
                throw new RuntimeException('Invalid journal record.');
            }
            if ($phase === 'report') {
                if (isset($seen[$id]) || ! is_int($record['actor'] ?? null) || $record['actor'] <= 0
                    || ! in_array($record['action'] ?? null, ['read_report', 'unsupported'], true)
                    || ! in_array($record['outcome'] ?? null, ['allowed', 'denied', 'invalid_report', 'dependency_failure'], true)) {
                    throw new RuntimeException('Invalid report audit record.');
                }
                $seen[$id] = true;
                continue;
            }
            if (! is_int($target) || $target <= 0 || ! is_int($record['actor'] ?? null) || $record['actor'] <= 0
                || ! $this->valid_scope($record['prior'] ?? null) || ! $this->valid_scope($record['intended'] ?? null)) {
                throw new RuntimeException('Invalid journal target or scope.');
            }
            if ($phase === 'intent' && ! isset($pending[$target]) && ! isset($seen[$id])
                && ($record['action'] ?? null) === 'replace_assignment' && ($record['outcome'] ?? null) === 'pending'
                && $record['prior'] !== $record['intended']) {
                $seen[$id] = true;
                $pending[$target] = $record;
                continue;
            }
            $intent = $pending[$target] ?? [];
            $confirmed = match ([$phase, $record['action'] ?? null, $record['outcome'] ?? null]) {
                ['outcome', 'replace_assignment', 'applied'], ['recovery', 'reconcile_assignment', 'current_intended'] => $intent['intended'] ?? null,
                ['outcome', 'replace_assignment', 'not_applied'], ['recovery', 'reconcile_assignment', 'current_prior'] => $intent['prior'] ?? null,
                default => null,
            };
            if ($confirmed === null || ($record['actual'] ?? null) !== $confirmed
                || ($intent['operation'] ?? null) !== $id
                || $intent['prior'] !== $record['prior'] || $intent['intended'] !== $record['intended']
                || ($phase === 'outcome' && $record['actor'] !== $intent['actor'])) {
                throw new RuntimeException('Invalid journal transition.');
            }
            unset($pending[$target]);
        }
        if (! feof($file)) {
            throw new RuntimeException('Journal read failed.');
        }
        return $pending;
    }

    private function valid_scope(mixed $scope): bool
    {
        if (! is_array($scope) || ! array_is_list($scope) || count($scope) > 512) {
            return false;
        }
        $previous = 0;
        foreach ($scope as $id) {
            if (! is_int($id) || $id <= $previous) {
                return false;
            }
            $previous = $id;
        }
        return true;
    }
}
