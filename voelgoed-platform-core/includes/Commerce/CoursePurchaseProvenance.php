<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;

/** Inert value construction; no hooks, storage, payment verification or fulfilment. */
final class CoursePurchaseProvenance
{
    /** Return null only when the exact item has no stored or filtered opt-in. */
    public static function readOptionalOffering(int $productId, int $variationId): ?array
    {
        if ($productId <= 0 || $variationId < 0 || !function_exists('wc_get_product')) {
            throw new DomainException('Invalid Woo product identity.');
        }
        $parent = wc_get_product($productId);
        $item = $variationId > 0 ? wc_get_product($variationId) : $parent;
        if (!$parent || !$item) {
            // Woo permits payment of an ordinary order after catalogue deletion.
            foreach (array_filter([$productId, $variationId]) as $id) {
                if (self::storedValues($id, '_vgpc_course_terms_v1') !== []) {
                    throw new DomainException('Missing product for a configured offering.');
                }
            }
            return null;
        }
        if ($parent->get_id() !== $productId
            || $item->get_id() !== ($variationId ?: $productId)
            || ($variationId > 0 && ($item->get_type() !== 'variation' || $item->get_parent_id('edit') !== $productId))) {
            throw new DomainException('Invalid Woo product identity.');
        }
        $key = '_vgpc_course_terms_v1';
        $stored = self::storedValues($item->get_id(), $key);
        $rows = $item->get_meta($key, false, 'edit');
        if ($stored === [] && $rows === []) {
            if ($variationId > 0 && (self::storedValues($productId, $key) !== [] || $parent->get_meta($key, false, 'edit') !== [])) {
                throw new DomainException('Variation is missing its own course terms.');
            }
            return null;
        }
        return self::readOffering($productId, $variationId);
    }

    /** Read versioned opt-in terms on the exact Woo item and Masteriyo's reciprocal parent mapping. */
    public static function readOffering(int $productId, int $variationId): array
    {
        if ($productId <= 0 || $variationId < 0 || !function_exists('wc_get_product')) {
            throw new DomainException('Invalid Woo product identity.');
        }
        $parent = wc_get_product($productId);
        if (!$parent || $parent->get_id() !== $productId || !in_array($parent->get_type(), ['simple', 'variable', 'mto_course'], true)) {
            throw new DomainException('Unsupported course product.');
        }
        $item = $parent;
        if ($variationId > 0) {
            if ($parent->get_type() !== 'variable') {
                throw new DomainException('A variation requires a variable parent.');
            }
            $item = wc_get_product($variationId);
            if (!$item || $item->get_type() !== 'variation' || $item->get_id() !== $variationId || $item->get_parent_id('edit') !== $productId || $item->get_meta('_masteriyo_course_id', false, 'edit') !== [] || self::storedValues($variationId, '_masteriyo_course_id') !== []) {
                throw new DomainException('Unsupported or ambiguous course variation.');
            }
        } elseif ($parent->get_type() === 'variable') {
            throw new DomainException('A variable product requires an exact variation.');
        }
        $rawCourse = self::singleWooValue($parent, '_masteriyo_course_id');
        if ((!is_string($rawCourse) && !is_int($rawCourse)) || !preg_match('/^[1-9][0-9]*$/D', (string) $rawCourse)) {
            throw new DomainException('Missing Masteriyo mapping.');
        }
        $courseId = (int) $rawCourse;
        if ($courseId <= 0 || (string) $courseId !== (string) $rawCourse || get_post_type($courseId) !== 'mto-course') {
            throw new DomainException('Non-reciprocal Masteriyo mapping.');
        }
        if (self::storedValues($courseId, '_wc_product_id') !== [(string) $productId]) {
            throw new DomainException('Missing or ambiguous reciprocal Masteriyo mapping.');
        }
        $matches = get_posts([
            'post_type' => 'mto-course',
            'post_status' => get_post_stati(),
            'fields' => 'ids',
            'posts_per_page' => 2,
            'no_found_rows' => true,
            'cache_results' => false,
            'suppress_filters' => true,
            'meta_query' => [['key' => '_wc_product_id', 'value' => (string) $productId, 'compare' => '=']],
        ]);
        if (count($matches) !== 1 || (int) $matches[0] !== $courseId) {
            throw new DomainException('Ambiguous Masteriyo mapping.');
        }
        $terms = self::singleWooValue($item, '_vgpc_course_terms_v1');
        if (!is_array($terms) || !self::hasKeys($terms, ['revision', 'duration_seconds'])) {
            throw new DomainException('Missing versioned course terms.');
        }
        $offering = ['product_id' => $productId, 'variation_id' => $variationId, 'course_id' => $courseId, 'terms_revision' => $terms['revision'], 'duration_seconds' => $terms['duration_seconds']];
        self::validateOffering($offering);
        return $offering;
    }

    /** Construct only at the submitted checkout freeze point from trusted server-side terms. */
    public static function capture(array $offering, int $productId, int $variationId, int $beneficiaryId, string $now): array
    {
        self::validateOffering($offering);
        if ($productId !== $offering['product_id'] || $variationId !== $offering['variation_id']) {
            throw new InvalidArgumentException('Invalid course offering or checkout line.');
        }
        $snapshot = $offering + [
            'schema_version' => 1,
            'duration_basis' => 'verified_payment_activation',
            'beneficiary_user_id' => $beneficiaryId,
            'captured_at' => $now,
        ];
        try {
            return self::validateFrozen($snapshot);
        } catch (DomainException $e) {
            throw new InvalidArgumentException('Invalid course offering or authenticated checkout identity.', 0, $e);
        }
    }

    /** Validate historical facts without consulting the current product or course mapping. */
    public static function validateFrozen(array $snapshot): array
    {
        $keys = ['schema_version', 'product_id', 'variation_id', 'course_id', 'terms_revision', 'duration_basis', 'duration_seconds', 'beneficiary_user_id', 'captured_at'];
        if (!self::hasKeys($snapshot, $keys)
            || $snapshot['schema_version'] !== 1 || !is_int($snapshot['product_id']) || $snapshot['product_id'] <= 0
            || !is_int($snapshot['variation_id']) || $snapshot['variation_id'] < 0
            || !is_int($snapshot['course_id']) || $snapshot['course_id'] <= 0
            || !is_string($snapshot['terms_revision']) || $snapshot['terms_revision'] === '' || trim($snapshot['terms_revision']) !== $snapshot['terms_revision']
            || $snapshot['duration_basis'] !== 'verified_payment_activation'
            || !is_int($snapshot['duration_seconds']) || $snapshot['duration_seconds'] <= 0
            || !is_int($snapshot['beneficiary_user_id']) || $snapshot['beneficiary_user_id'] <= 0
            || !is_string($snapshot['captured_at']) || !self::validInstant($snapshot['captured_at'])) {
            throw new DomainException('Invalid frozen course purchase provenance.');
        }
        return $snapshot;
    }

    /** Replay checks immutable line identity, preserving original terms and capture time. */
    public static function replay(array $snapshot, int $productId, int $variationId, int $beneficiaryId): array
    {
        self::validateFrozen($snapshot);
        if ($snapshot['product_id'] !== $productId || $snapshot['variation_id'] !== $variationId || $snapshot['beneficiary_user_id'] !== $beneficiaryId) {
            throw new DomainException('Course purchase provenance conflicts with the frozen order line.');
        }
        return $snapshot;
    }

    /** Compare a fresh submitted-attempt candidate against the frozen values. */
    public static function replaySubmitted(array $snapshot, array $candidate): array
    {
        self::validateFrozen($snapshot);
        self::validateFrozen($candidate);
        $candidate['captured_at'] = $snapshot['captured_at'];
        foreach ($snapshot as $key => $value) {
            if ($candidate[$key] !== $value) {
                throw new DomainException('Submitted attempt conflicts with frozen provenance.');
            }
        }
        return $snapshot;
    }

    private static function validateOffering(array $offering): void
    {
        if (!self::hasKeys($offering, ['product_id', 'variation_id', 'course_id', 'terms_revision', 'duration_seconds'])
            || !is_int($offering['product_id']) || $offering['product_id'] <= 0
            || !is_int($offering['variation_id']) || $offering['variation_id'] < 0
            || !is_int($offering['course_id']) || $offering['course_id'] <= 0
            || !is_string($offering['terms_revision']) || $offering['terms_revision'] === '' || trim($offering['terms_revision']) !== $offering['terms_revision']
            || !is_int($offering['duration_seconds']) || $offering['duration_seconds'] <= 0) {
            throw new InvalidArgumentException('Invalid course offering.');
        }
    }

    /** Woo's all-values edit-context getter returns WC_Meta_Data rows. */
    private static function singleWooValue(object $product, string $key): mixed
    {
        $rows = $product->get_meta($key, false, 'edit');
        $stored = self::storedValues($product->get_id(), $key);
        $row = is_array($rows) && count($rows) === 1 ? reset($rows) : null;
        if (count($stored) !== 1 || !is_string($stored[0]) || !is_object($row)
            || $row->value !== maybe_unserialize($stored[0])) {
            throw new DomainException('Missing, ambiguous or filtered Woo course metadata: ' . $key);
        }

        return $row->value;
    }

    /**
     * WordPress metadata filters can short-circuit even raw getters. Read at
     * most two stored rows to detect duplicates, including identical values.
     */
    private static function storedValues(int $id, string $key): array
    {
        global $wpdb;
        $values = $wpdb->get_col($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 2",
            $id,
            $key,
        ));
        if ($wpdb->last_error !== '' || !is_array($values)) {
            throw new DomainException('Could not read stored course metadata.');
        }

        return $values;
    }

    private static function hasKeys(array $value, array $expected): bool
    {
        $actual = array_keys($value);
        sort($actual);
        sort($expected);
        return $actual === $expected;
    }

    private static function validInstant(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d\TH:i:s\Z') === $value;
    }
}
