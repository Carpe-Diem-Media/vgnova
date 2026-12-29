<?php
/**
 * Display exclusions only. FCM and Woo own selection, Bricks owns layout.
 * No saved audiences, changes to access, or replacement recommendations.
 */
use Voelgoed\PlatformCore\Event\EventParticipationBricks;

function vg_pitch_public(int $id, string $type): bool
{
    $post = get_post($id);
    return $id > 0 && $post && $post->post_type === $type && $post->post_status === 'publish'
        && $post->post_password === '' && function_exists('pmpro_has_membership_access')
        && pmpro_has_membership_access($id);
}

function vg_pitch_event(int $id): bool
{
    if (!vg_pitch_public($id, 'tc_events') || !class_exists(EventParticipationBricks::class)) {
        return false;
    }
    $schedule = EventParticipationBricks::person_event_schedule(
        get_post_meta($id, 'event_date_time', true),
        get_post_meta($id, 'event_end_date_time', true)
    );
    return $schedule && time() < $schedule[1];
}

function vg_pitch_unit($product): bool
{
    if (!$product->is_purchasable() || !$product->is_in_stock()) {
        return false;
    }
    if ($product->managing_stock() && !$product->backorders_allowed()) {
        // Woo resolves both the quantity and reservations against the stock owner.
        if ($product->get_stock_quantity() - wc_get_held_stock_quantity($product) < 1) {
            return false;
        }
    }
    $user = get_current_user_id();
    if ($user && $product->is_downloadable()) {
        foreach (wc_get_customer_available_downloads($user) as $download) {
            if ((int) $download['product_id'] === $product->get_id()) {
                return false;
            }
        }
    }
    return true;
}

function vg_pitch_product(int $id): bool
{
    global $pmprowoo_product_levels;
    if (!vg_pitch_public($id, 'product') || !function_exists('wc_get_product')) {
        return false;
    }
    $product = wc_get_product($id);
    if (!$product || !$product->is_visible() || !in_array($product->get_catalog_visibility(), ['visible', 'catalog'], true)
        || $product->is_type(['mto_course', 'mto_course_recurring']) || $product->get_meta('_masteriyo_course_id')) {
        return false;
    }
    if ($product->get_meta('_tc_is_ticket') === 'yes' && !vg_pitch_event((int) $product->get_meta('_event_name'))) {
        return false;
    }
    $level = (int) ($pmprowoo_product_levels[$id] ?? 0);
    if ($level || (int) $product->get_meta('_membership_product_level')) {
        if ($level <= 0 || $level !== (int) $product->get_meta('_membership_product_level')
            || !function_exists('pmpro_hasMembershipLevel') || (get_current_user_id() && pmpro_hasMembershipLevel($level))) {
            return false;
        }
    }
    if ($product->is_type(['variable', 'variable-subscription'])) {
        foreach ($product->get_available_variations('objects') as $variation) {
            if ($variation->variation_is_active() && vg_pitch_unit($variation)) {
                return true;
            }
        }
        return false;
    }
    return vg_pitch_unit($product);
}

function vg_pitch_course(int $id): bool
{
    if (!vg_pitch_public($id, 'mto-course') || !function_exists('masteriyo_get_course')) {
        return false;
    }
    $course = masteriyo_get_course($id);
    $terms = get_the_terms($id, 'course_visibility');
    if (!$course || !$course->is_visible() || is_wp_error($terms)
        || ($terms && in_array('exclude-from-catalog', wp_list_pluck($terms, 'name'), true))) {
        return false;
    }
    $product_id = (int) get_post_meta($id, '_wc_product_id', true);
    $user = get_current_user_id();
    if ($user) {
        $record = masteriyo_get_user_course_by_user_and_course($user, $id);
        // An active row can outlive the enrolment window until the expiry job runs.
        if (($record && $record->get_status() === 'active' && masteriyo_can_start_course($course, $user))
            || masteriyo_course_order_awaiting_payment($id, $user)) {
            return false;
        }
        // Masteriyo's payment helper only checks native orders. Its Woo bridge
        // records the external order on the enrolment, including inactive rows.
        $order_id = $record ? (int) $record->get_meta('_wc_order_id') : 0;
        $order = $product_id && $order_id && function_exists('wc_get_order') ? wc_get_order($order_id) : false;
        if ($order && (int) $order->get_customer_id() === $user && $order->has_status('on-hold')) {
            foreach ($order->get_items() as $item) {
                if ((int) $item->get_product_id() === $product_id) {
                    return false;
                }
            }
        }
    }
    if (!$product_id) {
        return $course->get_price_type() === 'free' || $course->get_access_mode() === 'open';
    }
    // A course can use a hidden backing product. Never promote that product directly.
    $product = function_exists('wc_get_product') ? wc_get_product($product_id) : false;
    return $course->is_purchasable() && $product && vg_pitch_public($product_id, 'product') && $product->is_type(['mto_course', 'mto_course_recurring'])
        && (int) $product->get_meta('_masteriyo_course_id') === $id && vg_pitch_unit($product);
}

function vg_pitch_products(array $ids): array
{
    return array_values(array_filter($ids, static fn($id) => (int) $id > 0 && vg_pitch_product((int) $id)));
}

add_action('template_redirect', static function () {
    $featured = is_singular('post') || is_tax('content_topic');
    $product = is_singular('product');
    $cart = function_exists('is_cart') && is_cart();
    if (is_admin() || wp_is_serving_rest_request() || (!$featured && !$product && !$cart) || is_preview() || is_feed() || wp_doing_ajax()
        || (function_exists('bricks_is_builder') && bricks_is_builder())) {
        return;
    }
    if (is_user_logged_in()) {
        if (headers_sent() || (defined('DONOTCACHEPAGE') && !DONOTCACHEPAGE)) {
            return;
        }
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
    }
    if ($featured) {
        // Run before ACF's formatted-value cache. Null leaves native formatting intact.
        add_filter('acf/pre_format_value', static function ($prior, $raw, $store, $field) {
            if ($prior !== null || $store !== 'featured-content-manager' || empty($field['name'])
                || !function_exists('vg_article_featured_context_field') || $field['name'] !== vg_article_featured_context_field()) {
                return $prior;
            }
            if (is_singular('post')) {
                $contexts = wp_get_post_terms(get_queried_object_id(), 'commercial_context', ['fields' => 'slugs']);
                if ($contexts !== ['editorial']) {
                    return false;
                }
            }
            $id = is_numeric($raw) ? (int) $raw : 0;
            $show = $id > 0 && match (get_post_type($id)) {
                'product' => vg_pitch_product($id),
                'tc_events' => vg_pitch_event($id),
                'mto-course' => vg_pitch_course($id),
                default => false,
            };
            return $show ? null : false;
        }, 20, 4);
    }
    if ($product || $cart) {
        // Intersect the final native collection. An empty post__in would select everything.
        add_filter('query_loop_block_query_vars', static function ($query, $block) {
            if (!empty($block->context['query']['isProductCollectionBlock']) && in_array($block->context['collection'] ?? '', [
                'woocommerce/product-collection/upsells', 'woocommerce/product-collection/cross-sells',
            ], true)) {
                $query['post__in'] = vg_pitch_products($query['post__in'] ?? []) ?: [0];
            }
            return $query;
        }, 20, 2);
        add_filter('woocommerce_cart_crosssell_ids', 'vg_pitch_products');
        add_filter('woocommerce_product_get_upsell_ids', static function ($ids) {
            return wc_get_loop_prop('name') === 'up-sells' ? vg_pitch_products($ids) : $ids;
        });
    }
}, 5);

// Woo also builds cart cross-sells inside batch subrequests. WordPress keeps
// the outer route in query_vars while dispatching the nested cart handler.
// Do not change public product schemas, related products or order links.
add_filter('woocommerce_cart_crosssell_ids', static function ($ids) {
    global $wp;
    if (wp_is_serving_rest_request() && preg_match('~^/wc/store/v1/(?:cart(?:/|$)|batch/?$)~', $wp->query_vars['rest_route'] ?? '')) {
        return vg_pitch_products($ids);
    }
    return $ids;
});
