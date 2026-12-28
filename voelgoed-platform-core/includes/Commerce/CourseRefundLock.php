<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Automattic\WooCommerce\StoreApi\Utilities\OrderController;
use WC_Order;
use WC_Order_Refund;

/** Woo saves a refund child before its parent. Serialize both writers beyond the order lease TTL. */
final class CourseRefundLock
{
    private static array $held = [];

    public static function register(): void
    {
        // wc_create_refund catches exceptions here; WC_Abstract_Order::save can swallow them.
        add_action('woocommerce_create_refund', [self::class, 'before'], PHP_INT_MAX);
        add_action('woocommerce_before_order_refund_object_save', [self::class, 'before'], PHP_INT_MIN);
        add_action('woocommerce_after_order_refund_object_save', [self::class, 'after'], PHP_INT_MAX);
    }

    public static function before(WC_Order_Refund $refund): void
    {
        $id = $refund->get_parent_id('edit');
        $order = $id ? wc_get_order($id) : null;
        if (!$order instanceof WC_Order || $order->get_payment_method('edit') !== 'paystack'
            || !isset(PaystackAttempt::read($order)['course_lines'])) {
            return;
        }
        PaystackAttempt::require(OrderController::lock_order($id, 0));
        if ((self::$held[$id] ?? null) !== $refund) {
            PaystackAttempt::require(self::enter($id, $refund));
        }
    }

    public static function after(WC_Order_Refund $refund): void
    {
        $id = $refund->get_parent_id('edit');
        if ((self::$held[$id] ?? null) === $refund) {
            self::leave($id);
        }
    }

    private static function key(int $id): string
    {
        global $wpdb;
        return 'vgpc_refund_' . substr(hash('sha256', "$wpdb->prefix:$id"), 0, 40);
    }

    public static function enter(int $id, ?WC_Order_Refund $refund = null): bool
    {
        global $wpdb;
        if (isset(self::$held[$id])
            || (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', self::key($id))) !== '1') {
            return false;
        }
        self::$held[$id] = $refund ?? true;
        return true;
    }

    public static function check(int $id): void
    {
        global $wpdb;
        PaystackAttempt::require((self::$held[$id] ?? null) === true
            && (string) $wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', self::key($id))) === '1');
        // Avoid Woo's request-cached refund ID list. This integration requires HPOS.
        $child = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}wc_orders WHERE parent_order_id = %d AND type = 'shop_order_refund' LIMIT 1", $id
        ));
        PaystackAttempt::require(!$wpdb->last_error && $child === null);
    }

    public static function leave(int $id): void
    {
        global $wpdb;
        unset(self::$held[$id]);
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::key($id)));
    }
}
