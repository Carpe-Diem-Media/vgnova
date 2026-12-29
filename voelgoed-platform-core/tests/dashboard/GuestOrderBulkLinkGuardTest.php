<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Plugin;

if (!function_exists('esc_html__')) {
    function esc_html__(string $text, string $domain): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('__')) {
    function __(string $text, string $domain): string
    {
        return $text;
    }
}

if (!function_exists('wp_die')) {
    function wp_die(string $message, string $title, array $args): never
    {
        throw new RuntimeException($message, $args['response']);
    }
}

function wc_update_new_customer_past_orders(int $user_id): void
{
    foreach ($GLOBALS['vgpc_bulk_link_owners'] as &$owner) {
        if ($owner === 0) {
            $owner = $user_id;
        }
    }
}

final class GuestOrderBulkLinkGuardTest
{
    public function test_verification_event_retains_other_listeners_and_does_not_assign_orders(): void
    {
        $this->with_registration(function (): void {
            $hook = 'woocommerce_customer_email_verified';
            $observed = [];
            $GLOBALS['vgpc_bulk_link_owners'] = [0, 0, 23];
            $GLOBALS['wp_filter'][$hook] = (object) ['callbacks' => [
                10 => [
                    ['function' => 'wc_update_new_customer_past_orders'],
                    ['function' => static function (int $id) use (&$observed): void { $observed[] = $id; }],
                ],
            ]];

            foreach ([17, 17] as $id) {
                foreach ($GLOBALS['vgpc_actions'][$hook] ?? [] as $action) {
                    assert_same(PHP_INT_MIN, $action['priority']);
                    $action['callback']();
                }
                foreach ($GLOBALS['wp_filter'][$hook]->callbacks[10] as $entry) {
                    $entry['function']($id);
                }
            }

            assert_same([17, 17], $observed);
            assert_same([0, 0, 23], $GLOBALS['vgpc_bulk_link_owners']);
        });
    }

    public function test_both_legacy_report_entry_points_reject_the_mutation_before_rendering(): void
    {
        $this->with_registration(function (): void {
            foreach (['load-woocommerce_page_wc-reports', 'load-toplevel_page_wc-reports'] as $hook) {
                $handlers = $GLOBALS['vgpc_actions'][$hook] ?? [];
                assert_same(1, count($handlers));
                $guard = $handlers[0]['callback'];

                $_GET = ['page' => 'wc-reports', 'tab' => 'customers', 'report' => 'customer_list', 'refresh' => '17'];
                $guard();

                $_GET['link_orders'] = '17';
                $_REQUEST = [...$_GET, '_wpnonce' => 'fixture-valid-report-nonce'];
                try {
                    $guard();
                    throw new LogicException('Legacy report reached its native linking handler');
                } catch (RuntimeException $blocked) {
                    assert_same(403, $blocked->getCode());
                }
            }
        });
    }

    public function test_message_and_report_action_changes_are_narrow(): void
    {
        $this->with_registration(function (): void {
            $filters = $GLOBALS['vgpc_filters'];
            assert_same([], $filters['woocommerce_order_query_args'] ?? []);
            assert_same([], $filters['woocommerce_order_query'] ?? []);
            $report_filter = $filters['woocommerce_admin_user_actions'][10][0]['callback'];
            assert_same(['view' => 'view', 'refresh' => 'refresh'], $report_filter([
                'link' => 'bulk-link', 'view' => 'view', 'refresh' => 'refresh',
            ]));

            $translate = $filters['gettext_woocommerce'][10][0]['callback'];
            assert_same('unchanged translation', $translate('unchanged translation', 'Unrelated text'));
            foreach ([
                'Confirm your email address to check for past orders and link them to your account.',
                'Confirm your email address to check for past orders. A confirmation link was sent recently — please check your inbox.',
                "Once you've confirmed that %s is your email address, we'll link any past orders to your account.",
                'Confirming the email address also links any past guest orders placed with it to this account.',
            ] as $message) {
                $replacement = $translate($message, $message);
                assert_true($replacement !== $message);
                assert_same(substr_count($message, '%s'), substr_count($replacement, '%s'));
            }
        });
    }

    private function with_registration(callable $test): void
    {
        $actions = $GLOBALS['vgpc_actions'] ?? [];
        $filters = $GLOBALS['vgpc_filters'] ?? [];
        $hooks = $GLOBALS['wp_filter'] ?? [];
        $get = $_GET;
        $request = $_REQUEST;
        try {
            $GLOBALS['vgpc_actions'] = [];
            $GLOBALS['vgpc_filters'] = [];
            (new Plugin())->register();
            $test();
        } finally {
            $GLOBALS['vgpc_actions'] = $actions;
            $GLOBALS['vgpc_filters'] = $filters;
            $GLOBALS['wp_filter'] = $hooks;
            unset($GLOBALS['vgpc_bulk_link_owners']);
            $_GET = $get;
            $_REQUEST = $request;
        }
    }
}
