<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Plugin;

final class OrderTestIsolationTest
{
    public function test_checkout_keeps_native_listeners_and_removes_order_test_bypasses(): void
    {
        $callbacks = [
            'woocommerce_thankyou' => 'wpfi_admin_auto_complete_order',
            'woocommerce_after_checkout_validation' => 'wpfi_admin_skip_payment_method_validation',
            'woocommerce_payment_gateways' => 'wpfi_add_woo_order_test_gateway',
            'woocommerce_cart_needs_payment' => 'wpfi_admin_cart_needs_payment',
            'woocommerce_order_needs_payment' => 'wpfi_admin_order_needs_payment',
            'woocommerce_available_payment_gateways' => 'wpfi_admin_disable_payment_gateways',
            'wp_mail' => 'wpfi_disable_gateway_activation_email',
        ];
        $saved = $GLOBALS['wp_filter'] ?? [];
        $actions = $GLOBALS['vgpc_actions'] ?? [];
        $filters = $GLOBALS['vgpc_filters'] ?? [];
        try {
            $native = static fn ($value) => $value;
            foreach ($callbacks as $hook => $callback) {
                $GLOBALS['wp_filter'][$hook] = (object) ['callbacks' => [
                    10 => [['function' => $callback], ['function' => $native]],
                ]];
            }
            (new Plugin())->register();
            foreach ($callbacks as $hook => $callback) {
                assert_same([$native], array_column($GLOBALS['wp_filter'][$hook]->callbacks[10], 'function'));
            }
        } finally {
            $GLOBALS['wp_filter'] = $saved;
            $GLOBALS['vgpc_actions'] = $actions;
            $GLOBALS['vgpc_filters'] = $filters;
        }
    }
}
