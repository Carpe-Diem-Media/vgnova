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
     * A source is woo:<order-id>:<line-id> or perk:<redemption-id>, with
     * canonical positive decimal IDs in the local native provider namespace.
     *
     * preserve: retain eligible access; activation and restoration still require
     * their own native prerequisites.
     * withdraw: complete current evidence has no active grant; withdrawal still
     * requires a native mutation boundary and a fresh consistency check.
     * reconcile: evidence cannot establish a safe automatic decision.
     * restricted: preserve deliberate administrative or account restrictions.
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
        if (!$current || $beneficiary < 1 || $course < 1 || !array_is_list($grants)) {
            return 'reconcile';
        }

        $states = [];
        foreach ($grants as $grant) {
            if (!is_array($grant)) {
                return 'reconcile';
            }
            $source = $grant['source'] ?? null;
            $state = $grant['state'] ?? null;
            if (!is_string($source) || !self::canonical_source($source)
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

    private static function canonical_source(string $source): bool
    {
        $parts = explode(':', $source);
        $provider = array_shift($parts);
        if (count($parts) !== match ($provider) {
            'woo' => 2,
            'perk' => 1,
            default => 0,
        } || $parts === []) {
            return false;
        }

        foreach ($parts as $id) {
            if (preg_match('/\A[1-9][0-9]*\z/', $id) !== 1 || (string) (int) $id !== $id) {
                return false;
            }
        }
        return true;
    }
}
