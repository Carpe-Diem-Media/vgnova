<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use RuntimeException;
use WC_Order_Refund;

/** Opt-in only. Bridge cannot identify an individual ticket from a Woo quantity. */
final class TicketRefundGuard
{
    public static function register(): void
    {
        // Woo saves during tax and total calculation, but catches save exceptions.
        // The create hook must also reject the request before gateway and restock.
        add_action('woocommerce_before_order_refund_object_save', [self::class, 'beforeSave'], PHP_INT_MIN);
        add_action('woocommerce_create_refund', [self::class, 'beforeCreate'], PHP_INT_MIN, 2);
    }

    public static function beforeSave(WC_Order_Refund $refund): void
    {
        if (!$refund->get_id()) {
            self::validate($refund);
        }
    }

    public static function beforeCreate(WC_Order_Refund $refund, array $args): void
    {
        // wc_create_refund deletes the supplied refund on exception. Never veto an existing record.
        if (empty($args['refund_id'])) {
            self::validate($refund);
        }
    }

    private static function validate(WC_Order_Refund $refund): void
    {
        $targets = [];
        foreach ($refund->get_items() as $line) {
            if ((float) $line->get_quantity() !== 0.0) {
                $targets[(int) $line->get_meta('_refunded_item_id')] = true;
            }
        }
        if (!$targets) {
            return;
        }

        $orderId = $refund->get_parent_id('edit');
        $counts = [];
        foreach (get_posts([
            'post_type' => 'tc_tickets_instances',
            'post_parent' => $orderId,
            'post_status' => ['publish', 'trash'],
            'fields' => 'ids',
            'posts_per_page' => -1,
        ]) as $ticket) {
            $itemId = (int) get_post_meta($ticket, 'item_id', true);
            $counts[$itemId] = ($counts[$itemId] ?? 0) + 1;
        }

        $order = wc_get_order($orderId);
        $items = $order ? $order->get_items() : [];
        foreach ($targets as $itemId => $_) {
            $count = $counts[$itemId] ?? 0;
            $item = $items[$itemId] ?? null;
            if ($count > 1 || ($item && $item->get_quantity() > 1
                && ($count || get_post_meta($item->get_product_id(), '_tc_is_ticket', true) === 'yes'))) {
                throw new RuntimeException(
                    'Terugbetaling gestop. Hierdie bestelreël bevat meer as een kaartjie. '
                    . 'Laat die spesifieke kaartjie eers nagaan. Kies een kaartjie vir ’n gedeeltelike krediet en laat die hoeveelheid op 0. Laat die volle bestellingsaldo eers nagaan.'
                );
            }
        }
    }
}
