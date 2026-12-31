<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Automattic\WooCommerce\StoreApi\Utilities\OrderController;
use RuntimeException;
use WC_Order;
use WC_Order_Refund;

require_once __DIR__ . '/TicketRefundGuard.php';

/** Disabled until the native Woo/Bridge workflow and gateway have been qualified. */
final class TicketRefundAdmin
{
    private const SELECTION = '_vgpc_ticket_refund';
    private const PENDING = '_vgpc_ticket_refund_review';
    private const REVIEW = 'Terugbetaling gestop. Kies een ongebruikte kaartjie en gebruik die betaaldiens. Laat handmatige terugbetalings, die volle bestellingsaldo en onseker bedrae eers nagaan.';

    public static function register(): void
    {
        TicketRefundGuard::register();
        add_action('woocommerce_after_order_itemmeta', [self::class, 'render'], 10, 2);
        add_action('admin_enqueue_scripts', [self::class, 'script'], 30);
        add_action('woocommerce_before_order_refund_object_save', [self::class, 'beforeSave'], PHP_INT_MIN);
        add_action('woocommerce_create_refund', [self::class, 'beforeGateway'], PHP_INT_MIN, 2);
        add_action('wp_ajax_woocommerce_delete_refund', [self::class, 'protectDeletion'], 5);
    }

    public static function script(): void
    {
        if (!wp_script_is('wc-admin-order-meta-boxes', 'enqueued')) {
            return;
        }
        wp_add_inline_script('wc-admin-order-meta-boxes', <<<'JS'
jQuery(function ($) {
    const box = $('#woocommerce-order-items');
    box.on('change', '.vgpc-ticket', function () {
        const amount = this.selectedOptions[0].dataset.amount || '';
        $(this).closest('tr.item').find('input.refund_line_total')
            .val(amount.replace('.', woocommerce_admin.mon_decimal_point)).trigger('change');
    });
    box.on('woocommerce_order_meta_box_do_refund_ajax_data', function (_, data) {
        const selected = box.find('.vgpc-ticket option:selected').filter(function () { return this.value; });
        data.vgpc_ticket = selected.length > 1 ? 'multiple' : selected.val() || '';
        return data;
    });
});
JS);
    }

    private static function require(bool $ok): void
    {
        if (!$ok) {
            throw new RuntimeException(self::REVIEW);
        }
    }

    private static function cents(mixed $value): int
    {
        self::require(is_scalar($value) && !is_bool($value)
            && preg_match('/^(-?)([0-9]{1,12})(?:\.([0-9]{1,2})0*)?$/D', (string) $value, $parts) === 1);
        return ($parts[1] === '-' ? -1 : 1) * ((int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0'));
    }

    private static function staff(int $order): bool
    {
        return current_user_can('edit_shop_orders') && current_user_can('edit_shop_order', $order);
    }

    private static function unused(int $ticket): bool
    {
        return get_post_status($ticket) === 'publish'
            && !get_post_meta($ticket, '_tc_refunded', true)
            && in_array(get_post_meta($ticket, 'tc_checkins', true), ['', []], true)
            && in_array(get_post_meta($ticket, 'tc_checkouts', true), ['', []], true);
    }

    /** Perks changes the total only. The original simple-product subtotal is base × quantity. */
    private static function prices(WC_Order $order, int $line): array
    {
        $item = $order->get_items()[$line] ?? null;
        self::require($item && !$item->get_variation_id() && $item->get_quantity() > 1
            && get_post_meta($item->get_product_id(), '_tc_is_ticket', true) === 'yes'
            && self::cents($item->get_total_tax()) === 0);
        $quantity = (int) $item->get_quantity();
        $subtotal = self::cents($item->get_subtotal());
        self::require($quantity == $item->get_quantity() && $subtotal > 0 && $subtotal % $quantity === 0);
        $base = intdiv($subtotal, $quantity);
        $prices = [];
        foreach (get_posts([
            'post_type' => 'tc_tickets_instances', 'post_parent' => $order->get_id(),
            'post_status' => ['publish', 'trash', 'pending', 'private', 'draft', 'future'],
            'fields' => 'ids', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC',
        ]) as $id) {
            if ((int) get_post_meta($id, 'item_id', true) !== $line) {
                continue;
            }
            self::require((int) wp_get_post_parent_id($id) === $order->get_id()
                && (int) get_post_meta($id, 'ticket_type_id', true) === $item->get_product_id());
            $prices[$id] = $base;
        }
        self::require(count($prices) === $quantity);
        $holds = $order->get_meta('_vgmp_attendee_holds');
        self::require($holds === '' || is_array($holds));
        $seats = $holds[$line] ?? [];
        self::require(is_array($seats));
        $seen = [];
        foreach ($seats as $position => $seat) {
            $id = $seat['instance'] ?? null;
            $claim = $seat['id'] ?? null;
            $price = self::cents($seat['price'] ?? null);
            self::require(is_int($position) && $position >= 0 && $position < $quantity
                && is_int($id) && isset($prices[$id]) && $prices[$id] === $base
                && is_int($claim) && $claim > 0 && !isset($seen[$claim]) && $price > 0 && $price < $base);
            $seen[$claim] = true;
            $prices[$id] = $price;
        }
        self::require(array_sum($prices) === self::cents($item->get_total()));
        return $prices;
    }

    /** Bind one zero-quantity product credit to its actual native refund and original item. */
    private static function credit(WC_Order_Refund $refund): array
    {
        $lines = $refund->get_items(['line_item', 'fee', 'shipping']);
        $item = reset($lines);
        $amount = self::cents($refund->get_amount());
        self::require(count($lines) === 1 && $item->get_type() === 'line_item'
            && (float) $item->get_quantity() === 0.0 && $refund->get_currency() === 'ZAR'
            && $amount > 0 && self::cents($item->get_total()) === -$amount && self::cents($item->get_total_tax()) === 0);
        return [(int) $item->get_meta('_refunded_item_id'), $amount];
    }

    private static function choices(WC_Order $order, int $line, int $exclude = 0): array
    {
        $id = $order->get_id();
        self::require(self::staff($id) && $order->is_paid() && $order->get_date_paid()
            && $order->get_currency() === 'ZAR' && !$order->get_meta(self::PENDING));
        foreach ($order->get_items() as $item) {
            self::require($item->get_meta('_vgmp_claim_source') !== 'ticket_claim');
        }
        $prices = self::prices($order, $line);
        $balance = self::cents($order->get_total());
        $history = [];
        // Avoid WC_Order's request-cached refund ID list. A provisional child may already exist.
        foreach (wc_get_orders(['type'=>'shop_order_refund', 'parent'=>$id, 'limit'=>-1]) as $prior) {
            if ($prior->get_id() === $exclude) {
                continue;
            }
            [$original, $amount] = self::credit($prior);
            $record = $prior->get_meta(self::SELECTION);
            self::require($prior->get_parent_id() === $id && $prior->get_refunded_payment()
                && is_array($record) && ($record['line'] ?? null) === $original && ($record['amount'] ?? null) === $amount
                && in_array($record['mode'] ?? '', ['cancel','credit'], true) && is_int($record['ticket'] ?? null));
            $history[] = $prior->get_id();
            $balance -= $amount;
            if ($original === $line) {
                $ticket = $record['ticket'];
                self::require(isset($prices[$ticket]) && ($record['mode'] === 'cancel'
                    ? $prices[$ticket] === $amount && (int) get_post_meta($ticket, '_tc_refunded', true) === $prior->get_id()
                        && get_post_status($ticket) === 'trash'
                    : $amount < $prices[$ticket]));
                unset($prices[$ticket]);
            }
        }
        sort($history);
        $options = [];
        foreach ($prices as $ticket => $price) {
            if (self::unused($ticket)) {
                $name = trim(get_post_meta($ticket, 'first_name', true) . ' ' . get_post_meta($ticket, 'last_name', true));
                foreach (['cancel', 'credit'] as $mode) {
                    $action = "vgpc:$id:$line:$ticket:$price:$mode:$balance:$name:" . implode(',', $history);
                    $options["$mode:$ticket:" . wp_create_nonce($action)] = compact('line', 'ticket', 'mode', 'price', 'balance', 'name');
                }
            }
        }
        return $options;
    }

    public static function render($line, $item): void
    {
        if ($item->get_type() !== 'line_item' || $item->get_quantity() <= 1
            || get_post_meta($item->get_product_id(), '_tc_is_ticket', true) !== 'yes' || !self::staff($item->get_order_id())) {
            return;
        }
        try {
            $choices = self::choices($item->get_order(), (int) $line);
        } catch (RuntimeException) {
            $choices = [];
        }
        echo '<div class="refund" style="display:none">';
        if ($item->get_order()->get_meta(self::PENDING)) {
            echo '<p>Kontroleer die vorige terugbetaling by die betaaldiens. Moenie weer terugbetaal nie.</p>';
        } elseif ($choices) {
            echo '<label>Kaartjieterugbetaling <select class="vgpc-ticket"><option value="">Kies een kaartjie</option>';
            foreach ($choices as $token => $choice) {
                $price = number_format($choice['price'] / 100, 2, '.', '');
                $cancel = $choice['mode'] === 'cancel';
                $label = $cancel ? "Kanselleer en betaal R$price terug" : "Krediteer minder as R$price sonder kansellasie";
                if ($choice['name'] !== '') {
                    $label = $choice['name'] . ' — ' . $label;
                }
                printf('<option value="%s" data-amount="%s">#%d — %s</option>', esc_attr($token), $cancel ? $price : '', $choice['ticket'], esc_html($label));
            }
            echo '</select></label><p>Hou die hoeveelheid op 0. Vul die gedeeltelike krediet op die bestelreël in. Gebruik die betaaldiens.</p>';
        }
        echo '<p>Aanvaarding deur die betaaldiens bevestig nie vereffening nie. Die lid se voordeel bly gebruik.</p>';
        echo '<p>Laat gebruikte of ontbrekende kaartjies, handmatige terugbetalings en die volle bestellingsaldo eers nagaan.</p></div>';
    }

    private static function selection(WC_Order_Refund $refund): ?array
    {
        if (!doing_action('wp_ajax_woocommerce_refund_line_items')) {
            return null;
        }
        $id = $refund->get_parent_id();
        $order = wc_get_order($id);
        $token = $_POST['vgpc_ticket'] ?? '';
        if ($token === '') {
            $lines = $refund->get_items(['line_item', 'fee', 'shipping']);
            $targets = array_map(static fn($row) => (int) $row->get_meta('_refunded_item_id'), $lines);
            foreach ($order->get_items() as $key => $item) {
                if ($item->get_quantity() <= 1 || get_post_meta($item->get_product_id(), '_tc_is_ticket', true) !== 'yes') {
                    continue;
                }
                self::require(!in_array($key, $targets, true));
                // An order-level amount can exceed the unrelated rows entered in Woo.
                $allocated = 0;
                foreach ($lines as $row) {
                    $allocated -= self::cents($row->get_total()) + self::cents($row->get_total_tax());
                }
                self::require($allocated === self::cents($refund->get_amount()));
            }
            return null;
        }

        self::require((!defined('EMPTY_TRASH_DAYS') || EMPTY_TRASH_DAYS > 0)
            && is_string($token) && $id === (int) ($_POST['order_id'] ?? 0)
            && self::staff($id) && wp_verify_nonce($_POST['security'] ?? '', 'order-item')
            && ($_POST['api_refund'] ?? '') === 'true' && OrderController::lock_order($id, 0)
            && is_callable([$GLOBALS['tc_woocommerce_bridge'] ?? null, 'invalidate_event_sold_count_cache']));
        [$line, $amount] = self::credit($refund);
        $order->read_meta_data(true);
        $provisional = $refund->get_meta(self::SELECTION);
        if ($refund->get_id() && isset($provisional['ticket'])) {
            clean_post_cache($provisional['ticket']);
        }
        $choice = self::choices($order, $line, $refund->get_id())[$token] ?? null;
        self::require($choice && $amount < $choice['balance']
            && ($choice['mode'] === 'cancel' ? $amount === $choice['price'] : $amount < $choice['price']));
        return ['line'=>$line, 'ticket'=>$choice['ticket'], 'mode'=>$choice['mode'], 'amount'=>$amount];
    }

    public static function beforeSave(WC_Order_Refund $refund): void
    {
        if (!$refund->get_id() && ($record = self::selection($refund))) {
            $refund->update_meta_data(self::SELECTION, $record);
        }
    }

    public static function beforeGateway(WC_Order_Refund $refund, array $args): void
    {
        if (!empty($args['refund_id']) || !($record = self::selection($refund))) {
            return;
        }
        $id = $refund->get_parent_id();
        $rid = $refund->get_id();
        $saved = $rid ? wc_get_order($rid) : false;
        self::require($args['refund_payment'] && $rid > 0 && $saved instanceof WC_Order_Refund
            && $saved->get_parent_id() === $id && $saved->get_meta(self::SELECTION) === $record
            && self::credit($saved) === [$record['line'], $record['amount']]);

        // Woo may delete the child after a gateway timeout. Keep retries on hold until reviewed.
        $order = wc_get_order($id);
        $order->update_meta_data(self::PENDING, $rid);
        $order->save_meta_data();
        $order->read_meta_data(true);
        self::require((int) $order->get_meta(self::PENDING) === $rid);
        add_action('woocommerce_order_refunded', static function ($parent, $child) use ($id, $rid, $record): void {
            if ($parent === $id && $child === $rid) {
                self::finish($id, $rid, $record);
            }
        }, 15, 2);
    }

    private static function finish(int $id, int $rid, array $record): void
    {
        // Never throw through wc_create_refund after payment. It deletes the refund on exception.
        try {
            $order = wc_get_order($id);
            $order->read_meta_data(true);
            if ((int) $order->get_meta(self::PENDING) !== $rid) {
                return;
            }
            $refund = wc_get_order($rid);
            self::require($refund instanceof WC_Order_Refund && $refund->get_parent_id() === $id
                && $refund->get_refunded_payment() && $refund->get_meta(self::SELECTION) === $record
                && self::credit($refund) === [$record['line'], $record['amount']]);
            self::require(OrderController::lock_order($id, 0));
            if ($record['mode'] === 'cancel') {
                $ticket = $record['ticket'];
                // A scanner can update attendance in another request while the gateway runs.
                clean_post_cache($ticket);
                self::require(self::unused($ticket) && (self::prices($order, $record['line'])[$ticket] ?? null) === $record['amount']);
                update_post_meta($ticket, '_tc_refunded', $rid);
                self::require((int) get_post_meta($ticket, '_tc_refunded', true) === $rid
                    && wp_trash_post($ticket) && get_post_status($ticket) === 'trash');
                $GLOBALS['tc_woocommerce_bridge']->invalidate_event_sold_count_cache();
                do_action('tc_wb_tickets_refunded', $id, $rid);
            }
            $order->delete_meta_data(self::PENDING);
            $order->save_meta_data();
        } catch (\Throwable) {
            try {
                $order->add_order_note("Gaan terugbetaling #$rid en die kaartjiestatus na. Moenie weer terugbetaal nie.");
            } catch (\Throwable) {
                error_log("Ticket refund #$rid requires review.");
            }
        }
    }

    public static function protectDeletion(): void
    {
        check_ajax_referer('order-item', 'security');
        if (!current_user_can('edit_shop_orders')) {
            return;
        }
        foreach ((array) ($_POST['refund_id'] ?? []) as $id) {
            $refund = wc_get_order(absint($id));
            if ($refund instanceof WC_Order_Refund && $refund->get_meta(self::SELECTION)) {
                wp_die('Laat hierdie kaartjieterugbetaling eers nagaan. Verwydering kan die kaartjie heraktiveer.');
            }
        }
    }
}
