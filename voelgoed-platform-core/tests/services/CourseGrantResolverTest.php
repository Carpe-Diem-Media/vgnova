<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/Services/CourseGrantResolver.php';

use Voelgoed\PlatformCore\Services\CourseGrantResolver;

final class CourseGrantResolverTest
{
    public function test_evidence_decision_matrix(): void
    {
        $purchase = ['source' => 'woo:21:31', 'state' => 'valid', 'beneficiary' => 7, 'course' => 11];
        $membership = [...$purchase, 'source' => 'perk:45'];
        $refund = [...$purchase, 'state' => 'revoked'];
        $expiry = [...$membership, 'state' => 'expired'];
        $cases = [
            'purchase only' => [[$purchase], true, true, false, 'preserve'],
            'membership only' => [[$membership], true, true, false, 'preserve'],
            'overlap' => [[$purchase, $membership], true, true, false, 'preserve'],
            'purchase reversed' => [[$refund, $membership], true, true, false, 'preserve'],
            'membership expired' => [[$purchase, $expiry], true, true, false, 'preserve'],
            'final grant ended' => [[$refund, $expiry], true, true, false, 'withdraw'],
            'duplicate evidence' => [[$refund, $refund, $expiry], true, true, false, 'withdraw'],
            'unrelated line reversed' => [[$purchase, [...$refund, 'source' => 'woo:21:32']], true, true, false, 'preserve'],
            'incomplete coverage' => [[$refund], false, true, false, 'reconcile'],
            'unknown history' => [[$refund, [...$membership, 'state' => 'unknown']], true, true, false, 'reconcile'],
            'unavailable provider' => [[], false, true, false, 'reconcile'],
            'stale snapshot' => [[$purchase], true, false, false, 'reconcile'],
            'conflicting evidence' => [[$purchase, $refund], true, true, false, 'reconcile'],
            'invalid beneficiary' => [[[...$purchase, 'beneficiary' => 9]], true, true, false, 'reconcile'],
            'invalid course' => [[[...$purchase, 'course' => 12]], true, true, false, 'reconcile'],
            'pending only' => [[array_replace($purchase, ['state' => 'pending'])], true, true, false, 'withdraw'],
            'complete empty' => [[], true, true, false, 'withdraw'],
            'known valid with unknown' => [[$purchase, array_replace($membership, ['state' => 'unknown'])], true, true, false, 'preserve'],
            'known valid with incomplete coverage' => [[$purchase], false, true, false, 'preserve'],
            'non-list input' => [['some-key' => $purchase], true, true, false, 'reconcile'],
            'malformed entry' => [[true, $purchase], true, true, false, 'reconcile'],
            'missing identity' => [[['state' => 'valid', 'beneficiary' => 7, 'course' => 11]], true, true, false, 'reconcile'],
            'aliased line identity' => [[array_replace($purchase, ['source' => 'woo:021:31']), $purchase], true, true, false, 'reconcile'],
            'unsupported provider' => [[array_replace($purchase, ['source' => 'unknown:31'])], true, true, false, 'reconcile'],
            'overflowing redemption ID' => [[array_replace($membership, ['source' => 'perk:999999999999999999999999999'])], true, true, false, 'reconcile'],
            'administrative restriction over bad evidence' => [[null], false, false, true, 'restricted'],
            'administrative restriction' => [[$purchase], true, true, true, 'restricted'],
        ];
        foreach ($cases as $name => [$grants, $complete, $current, $restricted, $expected]) {
            if (CourseGrantResolver::decide(7, 11, $grants, $complete, $current, $restricted) !== $expected) {
                throw new RuntimeException($name);
            }
        }
    }

    public function test_restored_grant_changes_the_decision_without_activating_enrolment(): void
    {
        $expired = ['source' => 'perk:45', 'state' => 'expired', 'beneficiary' => 7, 'course' => 11];
        if (CourseGrantResolver::decide(7, 11, [$expired], true, true, false) !== 'withdraw') {
            throw new RuntimeException('Complete expired evidence must support withdrawal.');
        }
        $restored = array_replace($expired, ['state' => 'valid']);
        if (CourseGrantResolver::decide(7, 11, [$restored], true, true, false) !== 'preserve') {
            throw new RuntimeException('Restored evidence must support preservation.');
        }
    }
}
