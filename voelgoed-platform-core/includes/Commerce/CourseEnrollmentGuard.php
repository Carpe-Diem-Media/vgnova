<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use DomainException;
use Throwable;
use WC_Order;

/** Inactive adapter for the installed Masteriyo Woo writer callbacks. */
final class CourseEnrollmentGuard
{
    private object $vendor;

    private function __construct(object $vendor)
    {
        $this->vendor = $vendor;
    }

    /** Install only after the exact vendor callbacks have been registered. */
    public static function install(object $vendor): self
    {
        $hooks = [
            'woocommerce_new_order' => 'create_user_course',
            'woocommerce_update_order' => 'create_user_course',
            'woocommerce_order_status_changed' => 'change_order_status',
        ];
        foreach ($hooks as $hook => $method) {
            if (!is_callable([$vendor, $method]) || has_action($hook, [$vendor, $method]) !== 10) {
                throw new DomainException('Masteriyo writer hook is unavailable or has changed.');
            }
        }
        $guard = new self($vendor);
        foreach ($hooks as $hook => $method) {
            remove_action($hook, [$vendor, $method], 10);
            add_action($hook, [$guard, $method], 10, $method === 'create_user_course' ? 2 : 4);
        }
        return $guard;
    }

    /** Woo supplies the currently saving object as its second argument. */
    public function create_user_course(int $orderId, ?WC_Order $saving = null): void
    {
        $stored = wc_get_order($orderId);
        if (!$stored instanceof WC_Order || !$saving instanceof WC_Order || $saving->get_id() !== $orderId) {
            throw new DomainException('Cannot establish both order views for the Masteriyo writer.');
        }
        if ($this->shouldSkip([$stored, $saving])) {
            return;
        }
        $this->vendor->create_user_course($orderId);
    }

    public function change_order_status(int $orderId, string $from, string $to, ?WC_Order $order): void
    {
        if (!$order instanceof WC_Order || $order->get_id() !== $orderId) {
            throw new DomainException('Cannot establish the order for the Masteriyo status writer.');
        }
        if ($this->shouldSkip([$order])) {
            return;
        }
        $this->vendor->change_order_status($orderId, $from, $to, $order);
    }

    /**
     * Check both the reloaded writer view and staged save view. No order item
     * filter or request-global save state is installed, including on failure.
     * A native learning line alongside a managed line is unsupported here.
     *
     * @param list<WC_Order> $orders
     */
    private function shouldSkip(array $orders): bool
    {
        $views = [];
        $managed = false;
        foreach ($orders as $order) {
            $items = $order->get_items();
            $withheld = self::withheld($order, $items);
            $views[] = [$items, $withheld];
            $managed = $managed || $withheld !== [];
        }
        if (!$managed) {
            return false;
        }
        foreach ($views as [$items, $withheld]) {
            foreach ($items as $key => $item) {
                if (isset($withheld[$key])) {
                    continue;
                }
                $product = wc_get_product($item->get_product_id('edit'));
                if (!$product) {
                    // Both native writers skip products that no longer exist.
                    continue;
                }
                if (in_array($product->get_type(), ['mto_course_bundle', 'mto_course_bundle_recurring'], true)
                    || $product->get_meta('_masteriyo_course_id', true)
                    || $product->get_meta('_masteriyo_course_bundle_id', true)
                    || $item->get_meta('_masteriyo_course_id', true)
                    || $item->get_meta('_masteriyo_course_bundle_id', true)) {
                    throw new DomainException('Managed and native learning lines cannot share this basket.');
                }
            }
        }
        return true;
    }

    /**
     * Return the keys of lines that must not be handed to the native writer.
     * $items must be the exact view that the writer would receive, not a staged
     * substitute. A caller must separately account for staged lines on save.
     *
     * @param array<array-key, object> $items
     * @return array<array-key, bool>
     */
    public static function withheld(WC_Order $order, array $items): array
    {
        try {
            $record = PaystackAttempt::read($order);
        } catch (Throwable) {
            return array_fill_keys(array_keys($items), true);
        }

        if ($record !== []) {
            if (!array_key_exists('course_lines', $record)) {
                // Existing protected purchases without course evidence retain their legacy path.
                return [];
            }
            $withheld = [];
            foreach ($items as $key => $item) {
                if (isset($record['course_lines'][$item->get_id()])) {
                    $withheld[$key] = true;
                }
            }
            return $withheld;
        }

        $withheld = [];
        foreach ($items as $key => $item) {
            try {
                if (CoursePurchaseProvenance::readOptionalOffering(
                    (int) $item->get_product_id('edit'),
                    (int) $item->get_variation_id('edit')
                ) !== null) {
                    $withheld[$key] = true;
                }
            } catch (Throwable) {
                // An unreadable or malformed marker cannot safely be treated as unmanaged.
                $withheld[$key] = true;
            }
        }
        return $withheld;
    }
}
