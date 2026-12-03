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

        add_action('woocommerce_created_customer', [self::class, 'guard_masteriyo_guest_orders'], PHP_INT_MIN, 0);
        add_filter('woocommerce_checkout_registration_required', [self::class, 'require_checkout_account'], PHP_INT_MAX);
        $this->registered = true;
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

    /** Add course and native downloadable requirements to WooCommerce's checkout decision. */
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

            if ($product->is_downloadable() || self::is_masteriyo_course_product($product)) {
                return true;
            }
            $product_ids[] = $product->get_id();

            // Woo gives us the effective variation. Its parent can carry the course
            // mapping, while Woo's downloadable capability belongs to the variation.
            $parent_id = $product->get_parent_id();
            if ($parent_id > 0) {
                $parent = wc_get_product($parent_id);
                if ($parent instanceof \WC_Product) {
                    if (self::is_masteriyo_course_product($parent)) {
                        return true;
                    }
                } elseif ($course_provider_registered) {
                    // An unresolved parent can carry the course designation.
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

    private static function is_masteriyo_course_product(\WC_Product $product): bool
    {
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
