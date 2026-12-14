<?php
/** Read-only comparison of the mapped subscription catalogue. Run with wp eval-file. */

defined('WP_CLI') && WP_CLI || exit(1);

global $pmprowoo_product_levels;
if (home_url() !== 'http://localhost:10039' || ! class_exists('WC_Subscriptions_Product')
    || ! is_array($pmprowoo_product_levels) || ! $pmprowoo_product_levels) {
    WP_CLI::error('Expected the local membership catalogue, PMPro WooCommerce and Subscriptions.');
}

$checked = 0;
$issues = 0;
foreach ($pmprowoo_product_levels as $product_id => $level_id) {
    $parent = wc_get_product($product_id);
    if (! $parent || ! $parent->is_type('variable-subscription')) {
        WP_CLI::warning("Mapped product {$product_id} is not a variable subscription.");
        ++$issues;
        continue;
    }

    $periods = [];
    foreach ($parent->get_children() as $variation_id) {
        $variation = wc_get_product($variation_id);
        if (! $variation || ! $variation->is_type('subscription_variation')) {
            WP_CLI::warning("Invalid subscription variation {$variation_id}.");
            ++$issues;
            continue;
        }

        $periods[] = WC_Subscriptions_Product::get_interval($variation) . ':' . WC_Subscriptions_Product::get_period($variation);
        $catalogue = $variation->get_price();
        $recurring = WC_Subscriptions_Product::get_price($variation);
        ++$checked;
        if (! is_numeric($catalogue) || ! is_numeric($recurring)
            || wc_format_decimal($catalogue, wc_get_price_decimals()) !== wc_format_decimal($recurring, wc_get_price_decimals())) {
            WP_CLI::warning("Variation {$variation_id} (level {$level_id}) catalogue={$catalogue} recurring={$recurring}");
            ++$issues;
        }
    }

    sort($periods);
    if ($periods !== ['1:month', '1:year']) {
        WP_CLI::warning("Expected one monthly and one annual variation on product {$product_id}.");
        ++$issues;
    }
}

WP_CLI::log("Checked {$checked} variations across " . count($pmprowoo_product_levels) . ' mapped products.');
if ($issues) {
    WP_CLI::error("Found {$issues} catalogue issues. Verify the offer before publication.");
}
