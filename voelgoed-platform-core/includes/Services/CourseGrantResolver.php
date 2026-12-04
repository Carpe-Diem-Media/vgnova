<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Services;

final class CourseGrantResolver
{
    /**
     * Evaluates a single current snapshot of verified native evidence.
     *
     * Provider adapters must establish completeness and freshness. This decision
     * neither writes enrolment nor replaces native access checks.
     *
     * @param list<array{source: string, state: string, beneficiary: int, course: int}> $grants
     */
    public static function decide(
        int $beneficiary,
        int $course,
        array $grants,
        bool $complete,
        bool $current,
        bool $restricted,
    ): string {
        if ($restricted) {
            return 'restricted';
        }
        if (!$current || $beneficiary < 1 || $course < 1) {
            return 'reconcile';
        }

        $states = [];
        foreach ($grants as $grant) {
            $source = $grant['source'] ?? null;
            $state = $grant['state'] ?? null;
            if (!is_string($source) || $source === ''
                || ($grant['beneficiary'] ?? null) !== $beneficiary
                || ($grant['course'] ?? null) !== $course
                || !in_array($state, ['pending', 'valid', 'expired', 'revoked', 'unknown'], true)
                || (isset($states[$source]) && $states[$source] !== $state)) {
                return 'reconcile';
            }
            $states[$source] = $state;
        }

        if (in_array('valid', $states, true)) {
            return 'preserve';
        }

        return $complete && !in_array('unknown', $states, true) ? 'withdraw' : 'reconcile';
    }
}
