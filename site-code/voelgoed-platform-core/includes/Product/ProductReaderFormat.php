<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Product;

defined('ABSPATH') || exit;

/** Identifies account-required offers. Never grants a file or a licence. */
final class ProductReaderFormat
{
    private const KEY = 'field_vg_product_reader_format';
    private const NAME = 'product_reader_format';
    private const LABEL = 'Produk: Leesformaat';
    private const FORMATS = [
        'none' => 'Geen digitale boek nie',
        'ebook' => 'e-Boek',
        'audiobook' => 'Luisterboek',
    ];

    public function register(): void
    {
        add_action('acf/init', [$this, 'register_fields']);
        add_action('woocommerce_product_after_variable_attributes', [$this, 'render_variation'], 10, 3);
        add_action('woocommerce_save_product_variation', [$this, 'save_variation'], 10, 2);
        add_filter('woocommerce_checkout_registration_required', [$this, 'requires_account'], PHP_INT_MAX - 1);
    }

    public function register_fields(): void
    {
        acf_add_local_field_group([
            'key' => 'group_vg_product_reader',
            'title' => 'Produk: Digitale biblioteek',
            'fields' => [[
                'key' => self::KEY,
                'name' => self::NAME,
                'label' => self::LABEL,
                'type' => 'select',
                'choices' => self::FORMATS,
                'instructions' => 'Digitale boeke vereis ’n rekening. Kies die formaat per variasie as dit verskil. Hierdie keuse gee nie toegang tot lêers nie.',
            ]],
            'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'product']]],
        ]);
    }

    public function render_variation(int $index, array $data, \WP_Post $variation): void
    {
        if (! function_exists('get_field')) {
            return;
        }
        woocommerce_wp_select([
            'id' => self::NAME . '_' . $variation->ID,
            'name' => self::NAME . '[' . $index . ']',
            'label' => self::LABEL,
            'value' => get_field(self::KEY, $variation->ID, false) ?: '',
            'options' => ['' => 'Gebruik die produk se formaat'] + self::FORMATS,
        ]);
    }

    public function save_variation(int $id, int $index): void
    {
        // Woo validates the editor, nonce and variation ownership before this hook.
        $format = $_POST[self::NAME][$index] ?? null;
        if (function_exists('update_field') && is_string($format)
            && ($format === '' || isset(self::FORMATS[$format]))) {
            update_field(self::KEY, $format, $id);
        }
    }

    public function requires_account(bool $required): bool
    {
        if ($required || ! function_exists('WC') || ! ((WC()->cart ?? null) instanceof \WC_Cart)) {
            return $required;
        }

        foreach (WC()->cart->get_cart() as $item) {
            $product = $item['data'] ?? null;
            if (! $product instanceof \WC_Product) {
                continue;
            }
            $id = $product->get_id();
            $parent = $product->get_parent_id();
            if (! function_exists('get_field')) {
                // A missing ACF dependency must not turn a classified offer into guest checkout.
                if (metadata_exists('post', $id, self::NAME) || ($parent && metadata_exists('post', $parent, self::NAME))) {
                    return true;
                }
                continue;
            }
            $format = get_field(self::KEY, $id, false);
            if ($product instanceof \WC_Product_Variation && ! $format && $parent) {
                $format = get_field(self::KEY, $parent, false);
            }
            if ($format && $format !== 'none') {
                return true;
            }
        }
        return false;
    }
}
