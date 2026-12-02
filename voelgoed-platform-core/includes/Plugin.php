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
