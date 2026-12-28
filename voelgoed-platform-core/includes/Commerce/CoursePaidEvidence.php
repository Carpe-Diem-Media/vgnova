<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use DateTimeImmutable;
use DateTimeInterface;
use WC_Order;

require_once __DIR__ . '/PaystackAttempt.php';

/** Inactive, read-only qualification for a new self-purchase grant.
 * The caller must hold the order lease through its subsequent decision and write.
 */
final class CoursePaidEvidence
{
    /** Reload the order and protected record; never use current catalogue terms as purchase evidence. */
    public static function qualify(int $orderId, int $beneficiaryId, string $reference): array
    {
        PaystackAttempt::require($orderId > 0 && $beneficiaryId > 0 && $reference !== '');
        $order = wc_get_order($orderId);
        PaystackAttempt::require($order instanceof WC_Order && $order->get_id() === $orderId
            && $order->get_payment_method('edit') === 'paystack'
            && $order->get_data_store()->get_current_class_name() === PaystackOrderStore::class);
        $order->read_meta_data(true);
        $record = PaystackAttempt::read($order);
        PaystackAttempt::require(isset($record['course_lines']) && isset($record['snapshot'], $record['attempts'])
            && array_key_last($record['attempts']) === $reference);
        $attempt = $record['attempts'][$reference];
        $snapshot = $record['snapshot'];
        PaystackAttempt::require(is_array($attempt) && ($attempt['state'] ?? null) === 'paid'
            && is_int($attempt['transaction'] ?? null) && $attempt['transaction'] > 0
            && is_string($snapshot['merchant'] ?? null) && $snapshot['merchant'] !== ''
            && is_string($snapshot['domain'] ?? null) && $snapshot['domain'] !== ''
            && $snapshot['customer'] === $beneficiaryId
            && $order->get_meta('_paystack_txn_ref', true, 'edit') === $reference
            && $order->get_transaction_id('edit') === $reference
            && preg_match('/^' . $orderId . '_[0-9]+$/D', $reference) === 1
            && PaystackAttempt::persistedSnapshot($order, $snapshot['merchant'], $snapshot['domain']) === $snapshot
            && $order->is_paid() && $order->get_refunds() === []
            && $order->has_status(['processing', 'completed']));
        $created = $order->get_date_created('edit');
        $paid = $order->get_date_paid('edit');
        PaystackAttempt::require($created instanceof DateTimeInterface && $paid instanceof DateTimeInterface
            && $created->getTimestamp() <= $paid->getTimestamp());
        foreach ($record['course_lines'] as $lineId => $line) {
            $captured = new DateTimeImmutable($line['captured_at']); // validated by PaystackAttempt::read()
            $total = $snapshot['lines'][$lineId][3];
            PaystackAttempt::require($created->getTimestamp() <= $captured->getTimestamp()
                && $captured->getTimestamp() <= $paid->getTimestamp()
                && is_string($total) && preg_match('/^[0-9]{1,15}(?:\.[0-9]+)?$/D', $total) === 1
                && (float) wc_format_decimal($total, wc_get_price_decimals()) > 0);
        }
        return ['order_id' => $orderId, 'beneficiary_user_id' => $beneficiaryId,
            'reference' => $reference, 'transaction_id' => $attempt['transaction'],
            'course_lines' => $record['course_lines']];
    }
}
