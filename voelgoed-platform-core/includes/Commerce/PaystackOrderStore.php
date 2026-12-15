<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;

/** HPOS persists individual metadata operations before its optional order save. */
final class PaystackOrderStore extends OrdersTableDataStore
{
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
