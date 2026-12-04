<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/Services/CourseGrantResolver.php';

use Voelgoed\PlatformCore\Services\CourseGrantResolver;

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
    'administrative restriction' => [[$purchase], true, true, true, 'restricted'],
];
foreach ($cases as $name => [$grants, $complete, $current, $restricted, $expected]) {
    if (CourseGrantResolver::decide(7, 11, $grants, $complete, $current, $restricted) !== $expected) {
        throw new RuntimeException($name);
    }
}
echo count($cases) . " course grant decision cases passed\n";
