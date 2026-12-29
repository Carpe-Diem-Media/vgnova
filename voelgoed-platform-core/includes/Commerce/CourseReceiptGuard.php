<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Throwable;
use WC_Order;

/** Inactive until explicitly registered by the integration. */
final class CourseReceiptGuard
{
    private static ?object $releaseEmail = null;
    private static int $releaseOrder = 0;

    /** Scope the exception to one cloned email and order, including nested sends. */
    public static function release(object $email, int $orderId, callable $send): void
    {
        PaystackAttempt::require(self::$releaseEmail === null);
        self::$releaseEmail = $email;
        self::$releaseOrder = $orderId;
        try {
            $send();
        } finally {
            self::$releaseEmail = null;
            self::$releaseOrder = 0;
        }
    }

    public static function register(): void
    {
        add_filter('woocommerce_email_enabled_customer_processing_order', [self::class, 'enabled'], 10, 3);
        add_filter('woocommerce_email_enabled_customer_completed_order', [self::class, 'enabled'], 10, 3);
    }

    public static function enabled($enabled, $order, $email = null)
    {
        if (!$enabled || !$order instanceof WC_Order) {
            return $enabled;
        }

        if ($email === self::$releaseEmail && $order->get_id() === self::$releaseOrder) {
            return $enabled;
        }

        try {
            $record = PaystackAttempt::read($order);
            if ($record === []) {
                $record = CourseCheckout::pendingReceiptEvidence($order->get_id());
            }
            if (!array_key_exists('course_lines', $record)) {
                return $enabled;
            }
            $items = $order->get_items();
            $ids = [];
            foreach ($items as $item) {
                $id = $item->get_id();
                if (!is_int($id) || $id <= 0 || isset($ids[$id])) {
                    return false;
                }
                $ids[$id] = true;
            }
            $snapshotLines = $record['snapshot']['lines'] ?? null;
            if (!is_array($snapshotLines) || $ids === []) {
                return false;
            }
            $snapshotIds = array_fill_keys(array_keys($snapshotLines), true);
            if (array_diff_key($ids, $snapshotIds) || array_diff_key($snapshotIds, $ids)) {
                return false;
            }
            $courseIds = array_fill_keys(array_keys($record['course_lines']), true);
            return array_diff_key($ids, $courseIds) === [] ? false : $enabled;
        } catch (Throwable) {
            // Invalid protected evidence must never release a customer receipt.
            return false;
        }
    }
}
