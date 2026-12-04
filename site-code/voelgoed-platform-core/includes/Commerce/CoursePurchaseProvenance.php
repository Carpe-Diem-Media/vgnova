<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;

/** Pure candidate construction only. This class neither registers hooks nor writes order metadata. */
final class CoursePurchaseProvenance
{
    /**
     * The caller must obtain the offering from trusted server configuration and the beneficiary
     * from the authenticated checkout session. No checkout request fields may supply terms.
     * A caller must atomically persist the result only at the submitted checkout freeze point.
     */
    public static function capture(array $offering, int $productId, int $variationId, int $beneficiaryId, string $now, ?array $existing): array
    {
        $keys = ['product_id', 'variation_id', 'course_id', 'terms_revision', 'duration_seconds'];
        $actualKeys = array_keys($offering);
        sort($keys);
        sort($actualKeys);
        if ($actualKeys !== $keys || !is_int($offering['product_id']) || $offering['product_id'] <= 0
            || !is_int($offering['variation_id']) || $offering['variation_id'] < 0
            || !is_int($offering['course_id']) || $offering['course_id'] <= 0
            || !is_string($offering['terms_revision']) || trim($offering['terms_revision']) !== $offering['terms_revision']
            || $offering['terms_revision'] === '' || !is_int($offering['duration_seconds']) || $offering['duration_seconds'] <= 0
            || $beneficiaryId <= 0 || $productId !== $offering['product_id'] || $variationId !== $offering['variation_id']) {
            throw new InvalidArgumentException('Invalid course offering or authenticated checkout identity.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $now, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i:s\Z') !== $now) {
            throw new InvalidArgumentException('Invalid capture instant.');
        }
        $candidate = [
            'schema_version' => 1,
            'product_id' => $productId,
            'variation_id' => $variationId,
            'course_id' => $offering['course_id'],
            'terms_revision' => $offering['terms_revision'],
            'duration_basis' => 'activation',
            'duration_seconds' => $offering['duration_seconds'],
            'beneficiary_user_id' => $beneficiaryId,
            'captured_at' => $now,
        ];
        if ($existing === null) {
            return $candidate;
        }
        $candidate['captured_at'] = $existing['captured_at'] ?? null;
        $existingKeys = array_keys($existing);
        $candidateKeys = array_keys($candidate);
        sort($existingKeys);
        sort($candidateKeys);
        if ($candidateKeys !== $existingKeys || !is_string($candidate['captured_at'])) {
            throw new DomainException('Course purchase provenance conflicts with the frozen order line.');
        }
        foreach ($candidate as $key => $value) {
            if ($existing[$key] !== $value) {
                throw new DomainException('Course purchase provenance conflicts with the frozen order line.');
            }
        }
        $original = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $candidate['captured_at'], new DateTimeZone('UTC'));
        if ($original === false || $original->format('Y-m-d\TH:i:s\Z') !== $candidate['captured_at']) {
            throw new DomainException('Frozen capture instant is invalid.');
        }
        return $existing;
    }
}
