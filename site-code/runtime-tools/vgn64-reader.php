<?php
/** Inspect LocalWP catalogue and route configuration without requesting files or customer data. */
defined('WP_CLI') && WP_CLI || exit(1);

if (home_url() !== 'http://localhost:10039' || get_current_user_id() !== 0 || ! function_exists('wc_get_product')) {
    WP_CLI::error('Expected anonymous LocalWP with WooCommerce.');
}

$routes = rest_get_server()->get_routes();
$registered = [];
foreach ([
    '/vg-reader/v1/auth/login' => 'POST',
    '/vg-reader/v1/library' => 'GET',
    '/jwt-auth/v1/token' => 'POST',
    '/iqonic-api/api/v1/woocommerce/get-customer-orders' => 'GET',
    '/iqonic-api/api/v1/woocommerce/get-product-details' => 'POST',
    '/iqonic-api/api/v1/woocommerce/get-book-downloads' => 'POST',
] as $path => $method) {
    $registered[$path] = false;
    foreach ($routes[$path] ?? [] as $handler) {
        if (! empty($handler['methods'][$method])) {
            $registered[$path] = true;
            break;
        }
    }
}

$ids = get_posts([
    'post_type' => ['product', 'product_variation'],
    'post_status' => ['publish', 'draft', 'private'],
    'fields' => 'ids',
    'numberposts' => -1,
]);
$counts = ['catalogue_rows' => count($ids), 'downloadable' => 0, 'downloadable_with_files' => 0];
foreach ($ids as $id) {
    $product = wc_get_product($id);
    if (! $product) {
        WP_CLI::error('Unable to inspect the full catalogue.');
    }
    if ($product->is_downloadable()) {
        ++$counts['downloadable'];
        if ($product->get_downloads('edit')) {
            ++$counts['downloadable_with_files'];
        }
    }
}

WP_CLI::line(wp_json_encode([
    'registered_routes' => $registered,
    'catalogue' => $counts,
    'guest_checkout' => get_option('woocommerce_enable_guest_checkout'),
    'download_login_required' => get_option('woocommerce_downloads_require_login'),
    'grant_download_after_payment' => get_option('woocommerce_downloads_grant_access_after_payment'),
    'download_method' => get_option('woocommerce_file_download_method'),
]));
