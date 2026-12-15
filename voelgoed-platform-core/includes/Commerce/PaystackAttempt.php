<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Automattic\WooCommerce\StoreApi\Utilities\OrderController;
use DomainException;
use WC_Order;

/** One immutable checkout snapshot, with an append-only sequence of issued references. */
final class PaystackAttempt
{
    private const META = '_vgpc_paystack_v1';

    public static function require(bool $condition): void
    {
        if (!$condition) {
            throw new DomainException('Payment requires reconciliation.');
        }
    }

    public static function locked(int $id): WC_Order
    {
        self::require($id > 0 && OrderController::lock_order($id, 0));
        $order = wc_get_order($id);
        self::require($order instanceof WC_Order && $order->get_payment_method('edit') === 'paystack');
        $order->read_meta_data(true);
        return $order;
    }

    /** ZAR has two minor digits. Never round an inexact order into an acceptable payment. */
    private static function cents(string $decimal): int
    {
        self::require(preg_match('/^([0-9]{1,15})(?:\.([0-9]{1,2})0*)?$/D', $decimal, $m) === 1);
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    private static function snapshot(WC_Order $order, string $merchant, string $domain): array
    {
        $amount = self::cents((string) $order->get_total('edit'));
        $currency = $order->get_currency('edit');
        self::require($currency === 'ZAR' && $amount > 0);
        $lines = [];
        foreach ($order->get_items() as $item) {
            $id = $item->get_id();
            self::require($id > 0 && !isset($lines[$id]) && $item->get_product_id() > 0 && $item->get_quantity() > 0);
            $lines[$id] = [
                $item->get_product_id('edit'), $item->get_variation_id('edit'), $item->get_quantity('edit'),
                (string) $item->get_total('edit'), (string) $item->get_total_tax('edit'),
            ];
        }
        self::require($lines !== []);
        ksort($lines);
        return [
            'order' => $order->get_id(), 'customer' => $order->get_customer_id('edit'),
            'merchant' => $merchant, 'domain' => $domain, 'currency' => $currency,
            'amount' => $amount, 'lines' => $lines,
        ];
    }

    private static function read(WC_Order $order): array
    {
        $rows = $order->get_meta(self::META, false, 'edit');
        if (!$rows) {
            return [];
        }
        $record = reset($rows)->value;
        self::require(count($rows) === 1 && is_array($record['snapshot'] ?? null)
            && is_array($record['attempts'] ?? null) && $record['attempts'] !== []);
        return $record;
    }

    private static function write(WC_Order $order, array $record): void
    {
        self::require(OrderController::lock_order($order->get_id(), 0));
        $order->update_meta_data(self::META, $record);
        $order->save_meta_data();
        $order->read_meta_data(true);
        self::require(self::read($order) === $record);
    }

    /** Called before the vendor can overwrite its current reference. */
    public static function canIssue(WC_Order $order, string $merchant, string $domain): void
    {
        self::require($order->has_status(['pending', 'failed']) && !$order->get_date_paid()
            && !$order->get_transaction_id() && $order->needs_payment());
        $snapshot = self::snapshot($order, $merchant, $domain);
        $record = self::read($order);
        $current = $order->get_meta('_paystack_txn_ref', true, 'edit');
        if (!$record) {
            self::require(!$current && !$order->meta_exists('_paystack_txn_refs'));
            return;
        }
        self::require($snapshot === $record['snapshot'] && $current === array_key_last($record['attempts'])
            && $record['attempts'][$current]['state'] === 'declined');
    }

    /** Verify the persisted vendor reference and outgoing payload before transport. */
    public static function issue(WC_Order $order, string $merchant, string $domain, array $body): void
    {
        $snapshot = self::snapshot($order, $merchant, $domain);
        $record = self::read($order) ?: ['snapshot' => $snapshot, 'attempts' => []];
        $ref = $order->get_meta('_paystack_txn_ref', true, 'edit');
        self::require(is_string($ref) && preg_match('/^' . $order->get_id() . '_[0-9]+$/D', $ref) === 1
            && !isset($record['attempts'][$ref]) && $record['snapshot'] === $snapshot
            && ($body['reference'] ?? null) === $ref && ($body['amount'] ?? null) === $snapshot['amount']
            && ($body['currency'] ?? null) === $snapshot['currency'] && !isset($body['subaccount']));
        $record['attempts'][$ref] = ['state' => 'issued', 'transaction' => null];
        self::write($order, $record);
    }

    /** Runs on the native Verify response, before either vendor handler sees it. */
    public static function confirm(string $ref, string $merchant, string $domain, array $data): void
    {
        $order = self::locked((int) $ref);
        $record = self::read($order);
        self::require($record && $ref === array_key_last($record['attempts'])
            && $ref === $order->get_meta('_paystack_txn_ref', true, 'edit'));
        $attempt = &$record['attempts'][$ref];
        $snapshot = $record['snapshot'];
        $id = $data['id'] ?? null;
        $status = $data['status'] ?? null;
        $matches = $snapshot === self::snapshot($order, $merchant, $domain)
            && ($data['reference'] ?? null) === $ref && ($data['domain'] ?? null) === $domain
            && ($data['amount'] ?? null) === $snapshot['amount'] && ($data['currency'] ?? null) === $snapshot['currency']
            && is_int($id) && $id > 0 && ($attempt['transaction'] === null || $attempt['transaction'] === $id);

        if ($attempt['state'] === 'paid') {
            self::require($matches && $status === 'success' && $order->is_paid() && $order->get_transaction_id() === $ref);
            throw new DuplicateConfirmation();
        }
        self::require($attempt['state'] === 'issued');
        if (!$matches || !$order->has_status(['pending', 'failed']) || $order->get_date_paid() || $order->get_transaction_id()) {
            $attempt['state'] = 'conflict';
        } else {
            $attempt['transaction'] = $id;
            $attempt['state'] = match ($status) {
                'success' => 'applying',
                'failed' => 'declined',
                default => 'issued',
            };
        }
        self::write($order, $record);
        self::require($attempt['state'] === 'applying');
    }

    /** A crash before this point leaves a durable claim for manual reconciliation. */
    public static function paid(int $id, string $ref): void
    {
        $order = self::locked($id);
        $record = self::read($order);
        self::require(($record['attempts'][$ref]['state'] ?? null) === 'applying'
            && $order->is_paid() && $order->get_transaction_id() === $ref);
        $record['attempts'][$ref]['state'] = 'paid';
        self::write($order, $record);
    }
}

final class DuplicateConfirmation extends DomainException {}
