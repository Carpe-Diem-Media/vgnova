<?php
/**
 * Plugin Name: Voelgoed Masteriyo Course Products
 * Description: Keeps Masteriyo-linked WooCommerce products out of public catalog loops and redirects product singles to the canonical course URL.
 * Version: 1.0.1
 */

defined('ABSPATH') || exit;

function vg_masteriyo_course_product_is_frontend_request() {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return false;
    }

    return true;
}

function vg_masteriyo_course_product_get_course_id($product_id) {
    $product_id = absint($product_id);
    if (!$product_id || 'product' !== get_post_type($product_id)) {
        return 0;
    }

    $course_id = absint(get_post_meta($product_id, '_masteriyo_course_id', true));
    if ($course_id && 'mto-course' === get_post_type($course_id)) {
        return $course_id;
    }

    if (function_exists('wc_get_product')) {
        $product = wc_get_product($product_id);
        if ($product && in_array($product->get_type(), array('mto_course', 'mto_course_recurring'), true)) {
            $courses = get_posts(array(
                'post_type'      => 'mto-course',
                'post_status'    => 'any',
                'fields'         => 'ids',
                'posts_per_page' => 1,
                'meta_query'     => array(
                    array(
                        'key'   => '_wc_product_id',
                        'value' => $product_id,
                    ),
                ),
            ));

            if (!empty($courses[0])) {
                return absint($courses[0]);
            }
        }
    }

    return 0;
}

function vg_masteriyo_course_product_get_product_ids() {
    static $product_ids = null;

    if (is_array($product_ids)) {
        return $product_ids;
    }

    $product_ids = array();

    $by_meta = get_posts(array(
        'post_type'      => 'product',
        'post_status'    => 'any',
        'fields'         => 'ids',
        'posts_per_page' => -1,
        'meta_query'     => array(
            array(
                'key'     => '_masteriyo_course_id',
                'compare' => 'EXISTS',
            ),
        ),
    ));
    $product_ids = array_merge($product_ids, array_map('absint', $by_meta));

    if (taxonomy_exists('product_type')) {
        $by_type = get_posts(array(
            'post_type'      => 'product',
            'post_status'    => 'any',
            'fields'         => 'ids',
            'posts_per_page' => -1,
            'tax_query'      => array(
                array(
                    'taxonomy' => 'product_type',
                    'field'    => 'slug',
                    'terms'    => array('mto_course', 'mto_course_recurring'),
                ),
            ),
        ));
        $product_ids = array_merge($product_ids, array_map('absint', $by_type));
    }

    $linked_courses = get_posts(array(
        'post_type'      => 'mto-course',
        'post_status'    => 'any',
        'fields'         => 'ids',
        'posts_per_page' => -1,
        'meta_query'     => array(
            array(
                'key'     => '_wc_product_id',
                'compare' => 'EXISTS',
            ),
        ),
    ));

    foreach ($linked_courses as $course_id) {
        $linked_product_id = absint(get_post_meta($course_id, '_wc_product_id', true));
        if ($linked_product_id && 'product' === get_post_type($linked_product_id)) {
            $product_ids[] = $linked_product_id;
        }
    }

    $product_ids = array_values(array_unique(array_filter(array_map('absint', $product_ids))));

    return $product_ids;
}

function vg_masteriyo_course_product_exclude_ids($existing) {
    $existing = array_filter(array_map('absint', (array) $existing));
    $course_products = vg_masteriyo_course_product_get_product_ids();

    if (!$course_products) {
        return $existing;
    }

    return array_values(array_unique(array_merge($existing, $course_products)));
}

function vg_masteriyo_course_product_redirect_single() {
    if (!vg_masteriyo_course_product_is_frontend_request() || !is_singular('product')) {
        return;
    }

    $product_id = get_queried_object_id();
    $course_id = vg_masteriyo_course_product_get_course_id($product_id);

    if (!$course_id || 'publish' !== get_post_status($course_id)) {
        return;
    }

    // Woo has already processed this request on wp_loaded. Show its cart
    // and notices without permanently caching a purchase URL or replaying it.
    if (($_REQUEST['add-to-cart'] ?? null) === (string) $product_id && function_exists('wc_get_cart_url')) {
        wp_safe_redirect(wc_get_cart_url(), 303);
        exit;
    }

    $course_url = get_permalink($course_id);
    if (!$course_url) {
        return;
    }

    wp_safe_redirect($course_url, 301);
    exit;
}
add_action('template_redirect', 'vg_masteriyo_course_product_redirect_single', 1);

function vg_masteriyo_course_product_hide_from_main_queries($query) {
    if (!vg_masteriyo_course_product_is_frontend_request() || !$query instanceof WP_Query || !$query->is_main_query()) {
        return;
    }

    if (function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page())) {
        return;
    }

    $post_type = $query->get('post_type');
    $is_product_context = $query->is_post_type_archive('product') || $query->is_tax(array('product_cat', 'product_tag', 'product_visibility')) || 'product' === $post_type || (is_array($post_type) && in_array('product', $post_type, true));

    if (!$is_product_context) {
        return;
    }

    // Before the main query runs there is no post for a typed singular check.
    // Only bypass our exclusion when the named product can actually redirect.
    if ($query->is_singular() && 'product' === $post_type && $query->get('name')) {
        $product = get_page_by_path($query->get('name'), OBJECT, array('product'));
        $course_id = $product ? vg_masteriyo_course_product_get_course_id($product->ID) : 0;
        if ($course_id && 'publish' === get_post_status($course_id) && get_permalink($course_id)) {
            return;
        }
    }

    $query->set('post__not_in', vg_masteriyo_course_product_exclude_ids($query->get('post__not_in')));
}
add_action('pre_get_posts', 'vg_masteriyo_course_product_hide_from_main_queries');

function vg_masteriyo_course_product_hide_from_wc_queries($query) {
    if (!vg_masteriyo_course_product_is_frontend_request()) {
        return;
    }

    if (function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page())) {
        return;
    }

    if (is_object($query) && method_exists($query, 'get') && method_exists($query, 'set')) {
        $query->set('post__not_in', vg_masteriyo_course_product_exclude_ids($query->get('post__not_in')));
    }
}
add_action('woocommerce_product_query', 'vg_masteriyo_course_product_hide_from_wc_queries');

function vg_masteriyo_course_product_hide_from_shortcode_queries($query_args) {
    if (!vg_masteriyo_course_product_is_frontend_request() || !is_array($query_args)) {
        return $query_args;
    }

    $query_args['post__not_in'] = vg_masteriyo_course_product_exclude_ids(isset($query_args['post__not_in']) ? $query_args['post__not_in'] : array());

    return $query_args;
}
add_filter('woocommerce_shortcode_products_query', 'vg_masteriyo_course_product_hide_from_shortcode_queries');
