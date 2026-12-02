<?php
declare(strict_types=1);

namespace Masteriyo\Addons\WcIntegration {
    final class WcIntegrationAddon
    {
        public function maybe_enroll_guest_by_email(): void
        {
            throw new \RuntimeException('Unverified ownership callback ran');
        }

        public function create_user_course(): void
        {
        }
    }
}

namespace {
    use Masteriyo\Addons\WcIntegration\WcIntegrationAddon;
    use Voelgoed\PlatformCore\Plugin;

    if (!function_exists('remove_action')) {
        function remove_action(string $hook, callable $callback, int $priority): bool
        {
            foreach ($GLOBALS['wp_filter'][$hook]->callbacks[$priority] ?? [] as $key => $entry) {
                if ($entry['function'] === $callback) {
                    unset($GLOBALS['wp_filter'][$hook]->callbacks[$priority][$key]);
                    return true;
                }
            }
            return false;
        }
    }

    final class MasteriyoGuestOrderGuardTest
    {
        public function test_guard_removes_only_premature_reassignment(): void
        {
            $hook = 'woocommerce_created_customer';
            $prior = $GLOBALS['wp_filter'] ?? [];
            $priorActions = $GLOBALS['vgpc_actions'] ?? [];
            $addon = new WcIntegrationAddon();
            $unrelated = new class {
                public function maybe_enroll_guest_by_email(): void
                {
                }
            };
            $callback = [$addon, 'maybe_enroll_guest_by_email'];
            $other = [$unrelated, 'maybe_enroll_guest_by_email'];
            $order = [$addon, 'create_user_course'];
            $verify = static function (): void {};
            try {
                unset($GLOBALS['vgpc_actions'][$hook]);
                (new Plugin())->register();
                $registered = $GLOBALS['vgpc_actions'][$hook] ?? [];
                if (count($registered) !== 1 || $registered[0]['priority'] >= 10 || $registered[0]['accepted_args'] !== 0) {
                    throw new RuntimeException('Guard must run before the installed priority-10 callback');
                }
                $guard = $registered[0]['callback'];
                $guard(); // No provider loaded.

                // The add-on can register after Platform Core has booted.
                $GLOBALS['wp_filter'][$hook] = (object) ['callbacks' => [
                    10 => [
                        'masteriyo' => ['function' => $callback, 'accepted_args' => 3],
                        'other' => ['function' => $other, 'accepted_args' => 3],
                    ],
                ]];
                $GLOBALS['wp_filter']['woocommerce_new_order'] = (object) ['callbacks' => [
                    10 => [['function' => $order, 'accepted_args' => 1]],
                ]];
                $GLOBALS['wp_filter']['woocommerce_customer_email_verified'] = (object) ['callbacks' => [
                    10 => [['function' => $verify, 'accepted_args' => 1]],
                ]];

                $guard();
                $guard();
                $remaining = array_column($GLOBALS['wp_filter'][$hook]->callbacks[10], 'function');
                if ($remaining !== [$other]) {
                    throw new RuntimeException('Remove only the exact Masteriyo method');
                }
                if ($GLOBALS['wp_filter']['woocommerce_new_order']->callbacks[10][0]['function'] !== $order
                    || $GLOBALS['wp_filter']['woocommerce_customer_email_verified']->callbacks[10][0]['function'] !== $verify) {
                    throw new RuntimeException('Preserve native order enrolment and email verification callbacks');
                }
            } finally {
                $GLOBALS['wp_filter'] = $prior;
                $GLOBALS['vgpc_actions'] = $priorActions;
            }
        }
    }
}
