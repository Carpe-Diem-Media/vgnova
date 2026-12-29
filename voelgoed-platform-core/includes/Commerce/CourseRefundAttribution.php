<?php

declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use WC_Order;
use WC_Order_Refund;

/** Read-only attribution. The caller must authenticate the provider readback and binding. */
final class CourseRefundAttribution
{
    /**
     * $verified contains woo_refund_id, provider_refund_id, status, transaction,
     * reference, merchant, domain, amount (minor units), and currency. It must
     * come from a trusted binding and fresh provider readback, never a request.
     * Returns review or the exact managed line IDs and their replay identities.
     */
    public static function decide(WC_Order $order, WC_Order_Refund $refund, array $record, array $verified): array
    {
        try {
            return self::attribute($order, $refund, $record, $verified);
        } catch (\Throwable $e) {
            return ['status' => 'review', 'lines' => []];
        }
    }

    private static function require(bool $condition): void
    {
        if (!$condition) {
            throw new \UnexpectedValueException('Refund evidence is incomplete or ambiguous');
        }
    }

    /** Exact signed ZAR decimal to minor units, without rounding. */
    private static function cents(mixed $value): int
    {
        self::require(is_string($value) || is_int($value));
        self::require(preg_match('/^(-?)([0-9]{1,13})(?:\.([0-9]{1,2})0*)?$/D', (string) $value, $m) === 1);
        $amount = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0');
        return ($m[1] ?? '') === '-' ? -$amount : $amount;
    }

    private static function originalId(object $item): int
    {
        $rows = $item->get_meta('_refunded_item_id', false, 'edit');
        self::require(count($rows) === 1);
        $value = reset($rows)->value;
        self::require((is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]*$/D', (string) $value) === 1
            && (string) (int) $value === (string) $value);
        return (int) $value;
    }

    private static function attribute(WC_Order $order, WC_Order_Refund $refund, array $record, array $verified): array
    {
        $snapshot = $record['snapshot'] ?? [];
        $reference = $order->get_transaction_id('edit');
        $attempt = $record['attempts'][$reference] ?? [];
        self::require($order->get_id() > 0 && $refund->get_id() > 0 && $refund->get_parent_id('edit') === $order->get_id()
            && is_string($reference) && $reference !== '' && $order->get_date_paid('edit')
            && ($attempt['state'] ?? null) === 'paid' && is_int($attempt['transaction'] ?? null) && $attempt['transaction'] > 0
            && ($snapshot['order'] ?? null) === $order->get_id() && ($snapshot['customer'] ?? null) === $order->get_customer_id('edit')
            && ($snapshot['currency'] ?? null) === 'ZAR' && $order->get_currency('edit') === 'ZAR'
            && $refund->get_currency('edit') === 'ZAR' && is_array($snapshot['lines'] ?? null));
        PaystackAttempt::validateCourseLines($snapshot, $record['course_lines'] ?? null);
        $amount = self::cents($refund->get_amount('edit'));
        self::require($amount > 0 && ($verified['woo_refund_id'] ?? null) === $refund->get_id()
            && is_string($verified['provider_refund_id'] ?? null) && $verified['provider_refund_id'] !== ''
            && ($verified['status'] ?? null) === 'processed' && ($verified['transaction'] ?? null) === $attempt['transaction']
            && ($verified['reference'] ?? null) === $reference && ($verified['merchant'] ?? null) === ($snapshot['merchant'] ?? null)
            && is_string($snapshot['merchant'] ?? null) && $snapshot['merchant'] !== ''
            && ($verified['domain'] ?? null) === ($snapshot['domain'] ?? null) && is_string($snapshot['domain'] ?? null) && $snapshot['domain'] !== ''
            && ($verified['amount'] ?? null) === $amount && ($verified['currency'] ?? null) === 'ZAR');

        $refunds = $order->get_refunds();
        $matches = 0;
        $prior = [];
        foreach ($refunds as $other) {
            if ($other->get_id() === $refund->get_id()) {
                ++$matches;
                continue;
            }
            foreach ($other->get_items(['line_item', 'fee', 'shipping']) as $item) {
                $id = self::originalId($item);
                $net = self::cents($item->get_total('edit'));
                $tax = self::cents($item->get_total_tax('edit'));
                self::require($net <= 0 && $tax <= 0);
                $prior[$id] ??= [0, 0];
                $prior[$id][0] -= $net;
                $prior[$id][1] -= $tax;
            }
        }
        self::require($matches === 1);
        $original = $order->get_items(['line_item', 'fee', 'shipping']);
        $sum = 0;
        $seen = [];
        $selected = [];
        foreach ($refund->get_items(['line_item', 'fee', 'shipping']) as $item) {
            $id = self::originalId($item);
            self::require(!isset($seen[$id]) && isset($original[$id]) && $item->get_type() === $original[$id]->get_type());
            $seen[$id] = true;
            $total = self::cents($item->get_total('edit'));
            $tax = self::cents($item->get_total_tax('edit'));
            self::require($total <= 0 && $tax <= 0);
            // Woo caps the whole refund. Each allocation must also fit its remaining line balance.
            $line = $original[$id];
            [$usedNet, $usedTax] = $prior[$id] ?? [0, 0];
            self::require($usedNet - $total <= self::cents($line->get_total('edit'))
                && $usedTax - $tax <= self::cents($line->get_total_tax('edit')));
            $sum += -$total - $tax;
            if (!isset($record['course_lines'][$id])) {
                continue;
            }
            self::require(!isset($prior[$id]));
            $frozen = $snapshot['lines'][$id] ?? null;
            self::require(is_array($frozen) && count($frozen) === 5 && $line->get_type() === 'line_item'
                && $line->get_product_id('edit') === $frozen[0] && $line->get_variation_id('edit') === $frozen[1]
                && $line->get_quantity('edit') === $frozen[2] && self::cents($line->get_total('edit')) === self::cents($frozen[3])
                && self::cents($line->get_total_tax('edit')) === self::cents($frozen[4])
                && $item->get_product_id('edit') === $frozen[0] && $item->get_variation_id('edit') === $frozen[1]
                && $item->get_quantity('edit') === -$frozen[2] && $total === -self::cents($frozen[3])
                && $tax === -self::cents($frozen[4]));
            $selected[$id] = 'refund:' . $refund->get_id() . ':line:' . $id;
        }
        self::require($sum === $amount);
        ksort($selected, SORT_NUMERIC);
        return ['status' => 'attributed', 'lines' => $selected];
    }
}
