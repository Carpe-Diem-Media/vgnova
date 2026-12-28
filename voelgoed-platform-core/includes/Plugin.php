<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore;

use Voelgoed\PlatformCore\Bricks\DashboardDynamicData;
use Voelgoed\PlatformCore\Bricks\DashboardQueryProvider;
use Voelgoed\PlatformCore\Dashboard\AccessGuard;
use Voelgoed\PlatformCore\Dashboard\DashboardRegistry;
use Voelgoed\PlatformCore\Dashboard\DashboardRoutes;
use Voelgoed\PlatformCore\Dashboard\Navigation;
use Voelgoed\PlatformCore\Performance\CachePolicy;

/**
 * Wires the dashboard integration classes after WordPress has loaded plugins.
 *
 * Provider behaviour belongs in the focused services. This class only keeps
 * the registration order and optional integration boundaries in one place.
 */
final class Plugin
{
    /**
     * @var array<string, object>
     */
    private array $components = [];

    private bool $registered = false;

    public function register(): void
    {
        if ($this->registered) {
            return;
        }

        // Woo Order Test 4.2 completes an administrator's thank-you order even
        // when its gateway is disabled. Keep normal Woo payment checks intact.
        remove_action('woocommerce_thankyou', 'wpfi_admin_auto_complete_order');
        remove_action('woocommerce_after_checkout_validation', 'wpfi_admin_skip_payment_method_validation');
        remove_filter('woocommerce_payment_gateways', 'wpfi_add_woo_order_test_gateway');
        remove_filter('woocommerce_cart_needs_payment', 'wpfi_admin_cart_needs_payment');
        remove_filter('woocommerce_order_needs_payment', 'wpfi_admin_order_needs_payment');
        remove_filter('woocommerce_available_payment_gateways', 'wpfi_admin_disable_payment_gateways');
        remove_filter('wp_mail', 'wpfi_disable_gateway_activation_email');

        $this->components = [];

        $registry = new DashboardRegistry();
        $this->components['registry'] = $registry;

        $navigation = new Navigation($registry);
        $this->components['navigation'] = $navigation;

        $routes = new DashboardRoutes();
        $this->components['routes'] = $routes;

        $cache_policy = new CachePolicy();
        $this->components['cache_policy'] = $cache_policy;

        $this->register_component('access_guard', AccessGuard::class);
        $this->register_component('dynamic_data', DashboardDynamicData::class, [$registry, $cache_policy]);
        $this->register_component('query_provider', DashboardQueryProvider::class, [$registry]);

        foreach ($this->components as $component) {
            if (method_exists($component, 'register')) {
                $component->register();
            }
        }

        require_once __DIR__ . '/Commerce/PaystackAttempt.php';
        Commerce\PaystackAttempt::register();
        require_once __DIR__ . '/Commerce/CourseCheckout.php';
        Commerce\CourseCheckout::register();
        if (defined('VGPC_PAID_COURSE_FULFILMENT') && VGPC_PAID_COURSE_FULFILMENT === true) {
            require_once __DIR__ . '/Commerce/CourseFulfilment.php';
            Commerce\CourseFulfilment::register();
        }
        add_filter('woocommerce_payment_gateways', [self::class, 'guard_paystack'], 100);
        add_action('woocommerce_blocks_payment_method_type_registration', [self::class, 'guard_paystack_block'], 100);

        add_action('woocommerce_created_customer', [self::class, 'guard_masteriyo_guest_orders'], PHP_INT_MIN, 0);
        add_filter('woocommerce_checkout_registration_required', [self::class, 'require_checkout_account'], PHP_INT_MAX);
        add_action('woocommerce_customer_email_verified', [self::class, 'remove_bulk_guest_order_linker'], PHP_INT_MIN, 0);
        add_action('load-woocommerce_page_wc-reports', [self::class, 'block_legacy_guest_order_link_request'], PHP_INT_MIN);
        add_action('load-toplevel_page_wc-reports', [self::class, 'block_legacy_guest_order_link_request'], PHP_INT_MIN);
        add_filter('woocommerce_admin_user_actions', [self::class, 'remove_legacy_guest_order_link_action']);
        add_filter('gettext_woocommerce', [self::class, 'email_verification_message'], 10, 2);
        $this->registered = true;
    }

    private static function supports_paystack(): bool
    {
        return defined('WC_PAYSTACK_VERSION') && WC_PAYSTACK_VERSION === '5.9.0'
            && class_exists('WC_Gateway_Paystack')
            && is_callable([\Automattic\WooCommerce\StoreApi\Utilities\OrderController::class, 'lock_order']);
    }

    /** The vendor Block assumes its gateway exists whenever the Block is registered. */
    public static function guard_paystack_block(object $registry): void
    {
        if (defined('WC_PAYSTACK_VERSION') && !self::supports_paystack() && $registry->is_registered('paystack')) {
            $registry->unregister('paystack');
        }
    }

    /** Woo Paystack registers its primary gateway at priority 99. */
    public static function guard_paystack(array $methods): array
    {
        foreach ($methods as $index => $method) {
            if (!in_array($method, ['WC_Gateway_Paystack', 'WC_Gateway_Paystack_Subscriptions'], true)) {
                continue;
            }
            if (!self::supports_paystack()) {
                unset($methods[$index]);
                continue;
            }
            require_once __DIR__ . '/Commerce/PaystackGateway.php';
            $methods[$index] = Commerce\PaystackGateway::class;
        }
        return $methods;
    }

    /** Masteriyo 3.5.1 claims guest orders before WooCommerce verifies account email. */
    public static function guard_masteriyo_guest_orders(): void
    {
        global $wp_filter;

        $hook = 'woocommerce_created_customer';
        foreach ($wp_filter[$hook]->callbacks ?? [] as $priority => $callbacks) {
            foreach ($callbacks as $entry) {
                $callback = $entry['function'];
                if (is_array($callback)
                    && ($callback[0] ?? null) instanceof \Masteriyo\Addons\WcIntegration\WcIntegrationAddon
                    && ($callback[1] ?? null) === 'maybe_enroll_guest_by_email') {
                    remove_action($hook, $callback, $priority);
                }
            }
        }
    }

    /** Preserve the verification event while removing its native bulk ownership writer. */
    public static function remove_bulk_guest_order_linker(): void
    {
        remove_action('woocommerce_customer_email_verified', 'wc_update_new_customer_past_orders', 10);
    }

    /** The legacy customer report calls the writer directly from its page renderer. */
    public static function block_legacy_guest_order_link_request(): void
    {
        if (isset($_GET['link_orders'])) {
            wp_die(
                esc_html__('Bulk linking of guest orders is unavailable.', 'voelgoed-platform-core'),
                '',
                ['response' => 403]
            );
        }
    }

    /** Remove the report action that would submit a blocked request. */
    public static function remove_legacy_guest_order_link_action(array $actions): array
    {
        unset($actions['link']);
        return $actions;
    }

    /** Keep WooCommerce's own verification prompts, links and email templates. */
    public static function email_verification_message(string $translation, string $text): string
    {
        return match ($text) {
            'Confirm your email address to check for past orders and link them to your account.'
                => __('Confirm the email address for your account.', 'voelgoed-platform-core'),
            'Confirm your email address to check for past orders. A confirmation link was sent recently — please check your inbox.'
                => __('A confirmation link was sent recently. Please check your inbox.', 'voelgoed-platform-core'),
            "Once you've confirmed that %s is your email address, we'll link any past orders to your account."
                => __('Use the link below to confirm %s as your account email address.', 'voelgoed-platform-core'),
            'Confirming the email address also links any past guest orders placed with it to this account.'
                => __('This confirms the current email address for this account.', 'voelgoed-platform-core'),
            default => $translation,
        };
    }

    /** Add ticket, course and native downloadable requirements to WooCommerce's checkout decision. */
    public static function require_checkout_account(bool $required): bool
    {
        if ($required || ! function_exists('WC')) {
            return $required;
        }

        $cart = WC()->cart ?? null;
        if (! $cart instanceof \WC_Cart) {
            return false;
        }

        $course_provider_registered = post_type_exists('mto-course');
        $product_ids = [];
        foreach ($cart->get_cart() as $item) {
            $product = $item['data'] ?? null;
            if (! $product instanceof \WC_Product) {
                continue;
            }

            if ($product->is_downloadable() || self::is_ticket_or_course($product)) {
                return true;
            }
            $product_ids[] = $product->get_id();

            // Woo gives us the effective variation. Its parent can carry the course
            // mapping or ticket flag, while Woo's downloadable capability belongs to the variation.
            $parent_id = $product->get_parent_id();
            if ($parent_id > 0) {
                $parent = wc_get_product($parent_id);
                if ($parent instanceof \WC_Product) {
                    if (self::is_ticket_or_course($parent)) {
                        return true;
                    }
                } else {
                    // An unresolved parent can carry the ticket or course designation.
                    return true;
                }
                $product_ids[] = $parent_id;
            }
        }

        if ($product_ids === [] || ! $course_provider_registered) {
            return false;
        }

        // Masteriyo also stores the association on the course. Check all remaining
        // cart products in one query. Do not cache an empty result from a failed read.
        global $wpdb;
        $courses = get_posts([
            'post_type' => 'mto-course',
            'post_status' => 'any',
            'fields' => 'ids',
            'numberposts' => 1,
            'cache_results' => false,
            'meta_query' => [[
                'key' => '_wc_product_id',
                'value' => array_values(array_unique($product_ids)),
                'compare' => 'IN',
            ]],
        ]);

        // WP_Query returns [] both on a clean miss and when its ID query fails.
        return $wpdb->last_error !== '' || $courses !== [];
    }

    private static function is_ticket_or_course(\WC_Product $product): bool
    {
        if ($product->get_meta('_tc_is_ticket') === 'yes') {
            return true;
        }

        if (in_array($product->get_type(), ['mto_course', 'mto_course_recurring'], true)) {
            return true;
        }

        $course_id = $product->get_meta('_masteriyo_course_id');
        if (! is_int($course_id) && ! is_string($course_id)) {
            return false;
        }

        $course_id = filter_var($course_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $course_id !== false && get_post_type($course_id) === 'mto-course';
    }

    /**
     * @return array<string, object>
     */
    public function components(): array
    {
        return $this->components;
    }

    /**
     * @param array<int, mixed> $constructor_args
     */
    private function register_component(string $key, string $class, array $constructor_args = []): void
    {
        if (! class_exists($class)) {
            return;
        }

        $component = new $class(...$constructor_args);

        if (is_object($component)) {
            $this->components[$key] = $component;
        }
    }
}
