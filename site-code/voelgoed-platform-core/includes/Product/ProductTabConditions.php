<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Product;

defined('ABSPATH') || exit;

/** Exposes WooCommerce's own product-tab availability to paired Bricks elements. */
final class ProductTabConditions
{
    private const KEY = 'vg_woo_product_tab';
    private const TABS = ['description', 'additional_information', 'reviews'];

    public function register(): void
    {
        add_filter('bricks/conditions/options', [$this, 'register_option']);
        add_filter('bricks/conditions/result', [$this, 'filter_result'], 10, 3);
    }

    public function register_option(array $options): array
    {
        $options[] = [
            'key' => self::KEY,
            'group' => 'woocommerce',
            'label' => 'WooCommerce product tab available',
            'compare' => ['type' => 'select', 'options' => ['==' => 'is']],
            'value' => ['type' => 'select', 'options' => [
                'description' => 'Description',
                'additional_information' => 'Additional information',
                'reviews' => 'Reviews',
                'any' => 'Any supported tab',
            ]],
        ];
        return $options;
    }

    public function filter_result(bool $result, mixed $key, array $condition): bool
    {
        if ($key !== self::KEY) {
            return $result;
        }
        $value = $condition['value'] ?? '';
        if (($condition['compare'] ?? '==') !== '==' || ! in_array($value, [...self::TABS, 'any'], true)) {
            return false;
        }
        if (! function_exists('wc_get_product') || ! function_exists('get_post')) {
            return false;
        }
        $id = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
        if (class_exists('Bricks\\Database') && ! empty(\Bricks\Database::$page_data['preview_or_post_id'])) {
            $id = (int) \Bricks\Database::$page_data['preview_or_post_id'];
        }
        $context_post = get_post($id);
        $context_product = $context_post && ($context_post->post_type ?? '') === 'product' ? wc_get_product($id) : false;
        if (! $context_product instanceof \WC_Product) {
            return false;
        }

        // WooCommerce and extensions expect the current product and post globals.
        $had_post = array_key_exists('post', $GLOBALS);
        $had_product = array_key_exists('product', $GLOBALS);
        $previous_post = $GLOBALS['post'] ?? null;
        $previous_product = $GLOBALS['product'] ?? null;
        $GLOBALS['post'] = $context_post;
        $GLOBALS['product'] = $context_product;
        try {
            $tabs = apply_filters('woocommerce_product_tabs', []);
        } finally {
            if ($had_post) { $GLOBALS['post'] = $previous_post; } else { unset($GLOBALS['post']); }
            if ($had_product) { $GLOBALS['product'] = $previous_product; } else { unset($GLOBALS['product']); }
        }
        if (! is_array($tabs)) {
            return false;
        }
        if ($value === 'any') {
            return count(array_intersect(self::TABS, array_keys($tabs))) > 0;
        }
        return array_key_exists($value, $tabs);
    }
}
