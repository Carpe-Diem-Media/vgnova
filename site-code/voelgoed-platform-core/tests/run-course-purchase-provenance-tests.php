<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/Commerce/CoursePurchaseProvenance.php';

use Voelgoed\PlatformCore\Commerce\CoursePurchaseProvenance;

function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function rejects(callable $fn, string $message): void { try { $fn(); } catch (InvalidArgumentException|DomainException $e) { return; } throw new RuntimeException($message); }

$offering = ['product_id' => 12, 'variation_id' => 34, 'course_id' => 56, 'terms_revision' => 'rev-1', 'duration_seconds' => 2592000];
$captured = CoursePurchaseProvenance::capture($offering, 12, 34, 78, '2026-12-04T12:00:00Z', null);
check($captured['beneficiary_user_id'] === 78 && $captured['course_id'] === 56 && $captured['duration_basis'] === 'activation' && $captured['captured_at'] === '2026-12-04T12:00:00Z', 'capture must include the original beneficiary, course and instant');
check(CoursePurchaseProvenance::capture($offering, 12, 34, 78, '2026-12-05T12:00:00Z', $captured) === $captured, 'identical replay must preserve original capture instant');
rejects(fn () => CoursePurchaseProvenance::capture($offering, 12, 34, 79, '2026-12-05T12:00:00Z', $captured), 'beneficiary conflict must fail');
rejects(fn () => CoursePurchaseProvenance::capture(array_replace($offering, ['terms_revision' => 'rev-2']), 12, 34, 78, '2026-12-05T12:00:00Z', $captured), 'terms conflict must fail');
rejects(fn () => CoursePurchaseProvenance::capture(array_replace($offering, ['course_id' => 57]), 12, 34, 78, '2026-12-05T12:00:00Z', $captured), 'course conflict must fail');
rejects(fn () => CoursePurchaseProvenance::capture(array_replace($offering, ['duration_seconds' => 1]), 12, 34, 78, '2026-12-05T12:00:00Z', $captured), 'duration conflict must fail');
check(CoursePurchaseProvenance::capture($offering, 12, 34, 78, '2026-12-05T12:00:00Z', array_reverse($captured, true)) === array_reverse($captured, true), 'replay must not depend on metadata key order');
rejects(fn () => CoursePurchaseProvenance::capture($offering, 12, 35, 78, '2026-12-04T12:00:00Z', null), 'variation mismatch must fail');
rejects(fn () => CoursePurchaseProvenance::capture($offering, 12, 34, 0, '2026-12-04T12:00:00Z', null), 'guest must fail');
rejects(fn () => CoursePurchaseProvenance::capture(array_replace($offering, ['duration_seconds' => 0]), 12, 34, 78, '2026-12-04T12:00:00Z', null), 'invalid duration must fail');
rejects(fn () => CoursePurchaseProvenance::capture([], 12, 34, 78, '2026-12-04T12:00:00Z', null), 'missing configuration must fail');
rejects(fn () => CoursePurchaseProvenance::capture($offering, 12, 34, 78, '2026-02-30T12:00:00Z', null), 'invalid capture instant must fail');
rejects(fn () => CoursePurchaseProvenance::capture($offering, 12, 34, 78, '2026-12-04T12:00:00Z', ['course_id' => 56]), 'partial historical metadata must fail');
echo "PASS course purchase provenance contract\n";
