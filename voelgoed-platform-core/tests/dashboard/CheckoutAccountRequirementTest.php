<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Plugin;

class WC_Product
{
    public function __construct(
        private int $id,
        private string $type = 'simple',
        private bool $downloadable = false,
        private int $parent_id = 0,
        private array $meta = [],
        private bool $virtual = false,
    ) {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_type(): string
    {
        return $this->type;
    }

    public function is_downloadable(): bool
    {
        return $this->downloadable;
    }

    public function is_virtual(): bool
    {
        return $this->virtual;
    }

    public function get_parent_id(): int
    {
        return $this->parent_id;
    }

    public function get_meta(string $key): mixed
    {
        return $this->meta[$key] ?? '';
    }
}

final class WC_Cart
{
    public function __construct(private array $items)
    {
    }

    public function get_cart(): array
    {
        return $this->items;
    }
}

function WC(): ?object
{
    return $GLOBALS['vgpc_checkout_woo'] ?? null;
}

function wc_get_product(int $id): WC_Product|false
{
    return $GLOBALS['vgpc_checkout_parents'][$id] ?? false;
}

function get_post_type(int $id): string|false
{
    return $GLOBALS['vgpc_checkout_post_types'][$id] ?? false;
}

function post_type_exists(string $type): bool
{
    return $type === 'mto-course' && !empty($GLOBALS['vgpc_checkout_course_provider']);
}

function get_posts(array $args): array|false
{
    assert_same('mto-course', $args['post_type']);
    assert_same('ids', $args['fields']);
    assert_same(1, $args['numberposts']);
    assert_same('_wc_product_id', $args['meta_query'][0]['key']);
    assert_same('IN', $args['meta_query'][0]['compare']);

    if (!empty($GLOBALS['vgpc_checkout_query_failure'])) {
        return false;
    }

    return array_intersect($args['meta_query'][0]['value'], $GLOBALS['vgpc_checkout_reverse_ids'] ?? []) === []
        ? []
        : [500];
}

final class CheckoutAccountRequirementTest
{
    private const HOOK = 'woocommerce_checkout_registration_required';

    public function test_native_basket_decisions(): void
    {
        $physical = new WC_Product(100);
        $ticket = new WC_Product(101, meta: ['_tc_is_ticket' => 'yes']);
        $course = new WC_Product(102, 'mto_course', true);
        $download = new WC_Product(103, downloadable: true);
        $membership = new WC_Product(104);
        $this->with_filter(function (callable $required) use ($physical, $ticket, $course, $download, $membership): void {
            foreach ([
                'physical' => [false, false, [$physical]],
                'ticket' => [false, false, [$ticket]],
                'course' => [false, true, [$course]],
                'downloadable' => [false, true, [$download]],
                'native membership' => [true, true, [$membership]],
                'physical plus ticket' => [false, false, [$physical, $ticket]],
                'physical plus course' => [false, true, [$physical, $course]],
                'ticket plus downloadable' => [false, true, [$ticket, $download]],
                'independent native download on a ticket product' => [
                    false, true, [new WC_Product(105, downloadable: true, meta: ['_tc_is_ticket' => 'yes'])],
                ],
                'native subscription' => [true, true, [new WC_Product(106, 'subscription')]],
                'ordinary non-downloadable virtual product' => [false, false, [new WC_Product(107, virtual: true)]],
            ] as $name => [$incoming, $expected, $products]) {
                $this->cart($products);
                assert_same($expected, $required($incoming), $name);
            }
        });
    }

    public function test_native_variation_and_course_mappings(): void
    {
        $this->with_filter(function (callable $required): void {
            $GLOBALS['vgpc_checkout_course_provider'] = true;
            $GLOBALS['vgpc_checkout_post_types'] = [201 => 'mto-course', 202 => 'post'];
            $GLOBALS['vgpc_checkout_reverse_ids'] = [402];
            $GLOBALS['vgpc_checkout_parents'] = [
                401 => new WC_Product(401, downloadable: true),
                402 => new WC_Product(402),
                403 => new WC_Product(403, meta: ['_masteriyo_course_id' => '201']),
            ];

            foreach ([
                'effective downloadable variation' => [true, new WC_Product(301, 'variation', true, 999)],
                'non-downloadable variation of downloadable parent' => [false, new WC_Product(302, 'variation', false, 401)],
                'course parent via reverse mapping' => [true, new WC_Product(303, 'variation', false, 402)],
                'course parent via forward mapping' => [true, new WC_Product(304, 'variation', false, 403)],
                'simple product via reverse mapping' => [true, new WC_Product(402)],
                'simple product via forward mapping' => [true, new WC_Product(405, meta: ['_masteriyo_course_id' => 201])],
                'forward mapping to unrelated post type' => [false, new WC_Product(406, meta: ['_masteriyo_course_id' => 202])],
                'recognized course with malformed mapping' => [true, new WC_Product(407, 'mto_course', meta: ['_masteriyo_course_id' => ['invalid']])],
                'recognized recurring course without mapping' => [true, new WC_Product(408, 'mto_course_recurring')],
            ] as $name => [$expected, $product]) {
                $this->cart([$product]);
                assert_same($expected, $required(false), $name);
            }
        });
    }

    public function test_cart_lifecycle_and_optional_provider_failures(): void
    {
        $this->with_filter(function (callable $required): void {
            assert_same(false, $required(false), 'Woo absent');
            assert_same(true, $required(true), 'Preserve native true without Woo');
            $GLOBALS['vgpc_checkout_woo'] = (object) ['cart' => null];
            assert_same(false, $required(false), 'Cart not initialized');

            $this->cart([]);
            assert_same(false, $required(false), 'Empty cart');
            $GLOBALS['vgpc_checkout_woo']->cart = new WC_Cart([null, ['data' => new stdClass()], ['product_id' => 102]]);
            assert_same(false, $required(false), 'Non-product and malformed lines');

            $GLOBALS['vgpc_checkout_course_provider'] = true;
            $GLOBALS['vgpc_checkout_query_failure'] = true;
            $this->cart([new WC_Product(301, 'variation', false, 999)]);
            assert_same(false, $required(false), 'Unavailable parent or reverse lookup does not invent a requirement');
            $this->cart([new WC_Product(301, 'variation', true, 999)]);
            assert_same(true, $required(false), 'Known downloadable survives unavailable parent');
        });
    }

    public function test_authenticated_checkout_keeps_native_account_lifecycle(): void
    {
        $this->with_filter(function (callable $required): void {
            $GLOBALS['vgpc_current_user_id'] = 42;
            $this->cart([new WC_Product(102, 'mto_course')]);
            assert_same(true, $required(false), 'The basket still requires the account the shopper already has');
        });
    }

    private function cart(array $products): void
    {
        $GLOBALS['vgpc_checkout_woo'] = (object) [
            'cart' => new WC_Cart(array_map(static fn (WC_Product $product): array => ['data' => $product], $products)),
        ];
    }

    private function with_filter(callable $test): void
    {
        $globals = array_intersect_key($GLOBALS, array_flip(['vgpc_filters', 'vgpc_actions', 'vgpc_current_user_id']));
        try {
            unset($GLOBALS['vgpc_filters'][self::HOOK]);
            $GLOBALS['vgpc_current_user_id'] = 0;
            (new Plugin())->register();
            $callbacks = $GLOBALS['vgpc_filters'][self::HOOK] ?? [];
            assert_same([PHP_INT_MAX], array_keys($callbacks), 'Run after installed priority-10 native providers');
            assert_same(1, count($callbacks[PHP_INT_MAX]));
            assert_same(1, $callbacks[PHP_INT_MAX][0]['accepted_args']);
            $test($callbacks[PHP_INT_MAX][0]['callback']);
        } finally {
            foreach ($GLOBALS as $key => $value) {
                if (str_starts_with($key, 'vgpc_checkout_')) {
                    unset($GLOBALS[$key]);
                }
            }
            foreach (['vgpc_filters', 'vgpc_actions', 'vgpc_current_user_id'] as $key) {
                $GLOBALS[$key] = $globals[$key] ?? null;
            }
        }
    }
}
