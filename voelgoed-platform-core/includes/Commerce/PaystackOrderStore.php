<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;

/** HPOS persists individual metadata operations before its optional order save. */
final class PaystackOrderStore extends OrdersTableDataStore
{
    public function delete(&$order, $args = [])
    {
        $id = $order->get_id();
        $args = wp_parse_args($args, ['force_delete' => false, 'suppress_filters' => false]);
        if (!$id || !$args['force_delete'] || $order->get_data_store()->get_current_class_name() !== self::class) {
            return parent::delete($order, $args);
        }

        // Woo 11.3.1 skips backing-post cleanup for subclasses. Keep that step
        // between native row deletion and the first after-delete listener.
        if (!$args['suppress_filters']) {
            do_action('woocommerce_before_delete_order', $id, $order);
        }
        parent::delete($order, ['suppress_filters' => true] + $args);

        if (wc_get_container()->get(DataSynchronizer::class)->data_sync_is_enabled()) {
            wp_delete_post($id);
        } else {
            $this->handle_order_deletion_with_sync_disabled($id);
        }
        if (!$args['suppress_filters']) {
            do_action('woocommerce_delete_order', $id);
        }
    }

    public function add_meta(&$object, $meta)
    {
        PaystackAttempt::guardMeta($object, $meta, null);
        return parent::add_meta($object, $meta);
    }

    public function update_meta(&$object, $meta)
    {
        PaystackAttempt::guardMeta($object, $meta, $this->data_store_meta->get_metadata_by_id($meta->id));
        return parent::update_meta($object, $meta);
    }

    public function delete_meta(&$object, $meta)
    {
        PaystackAttempt::guardMeta($object, $meta, $this->data_store_meta->get_metadata_by_id($meta->id), true);
        return parent::delete_meta($object, $meta);
    }
}
