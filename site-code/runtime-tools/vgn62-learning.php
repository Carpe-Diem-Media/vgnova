<?php
/** Local catalogue inventory only. Never query learner, order or progress records. */
defined('WP_CLI') && WP_CLI || exit(1);

if (home_url() !== 'http://localhost:10039' || ! function_exists('masteriyo_get_course')
    || ! function_exists('wc_get_product') || ! function_exists('get_field')
    || ! function_exists('pmpro_has_membership_access') || get_current_user_id() !== 0
) {
    WP_CLI::error('Run on local Voelgoed with Masteriyo, WooCommerce, ACF and PMPro as a guest.');
}

$published = static fn(string $type, array $args = []) => get_posts([
    'post_type' => $type, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids',
] + $args);

$rows = [];
foreach ($published('mto-course') as $id) {
    $course = masteriyo_get_course($id);
    if (! $course) {
        WP_CLI::error("Masteriyo could not load course {$id}.");
    }
    $sections = $published('mto-section', ['post_parent' => $id]);
    // An empty post_parent__in would match every course's curriculum.
    $children = ['post_parent__in' => $sections, 'meta_key' => '_course_id', 'meta_value' => $id];
    $product_id = (int) get_post_meta($id, '_wc_product_id', true);
    $product = $product_id ? wc_get_product($product_id) : null;
    $terms = wp_get_post_terms($id, 'course_visibility', ['fields' => 'names']);
    if (is_wp_error($terms)) {
        WP_CLI::error("Cannot verify visibility for course {$id}.");
    }
    $certificate_id = function_exists('masteriyo_get_course_certificate_id') ? masteriyo_get_course_certificate_id($id) : 0;
    $rows[] = [
        'course' => $id,
        'catalogue_candidate' => $course->is_visible() && ! in_array('exclude-from-catalog', $terms, true)
            && ! post_password_required($id) && (bool) pmpro_has_membership_access($id),
        'lessons' => $sections ? count($published('mto-lesson', $children)) : 0,
        'quizzes' => $sections ? count($published('mto-quiz', $children)) : 0,
        'cohort' => $course->get_enable_cohort_mode(),
        'end_enabled' => $course->get_enable_end_date(),
        'woo_link' => ! $product_id ? 'none' : ($product && (int) $product->get_meta('_masteriyo_course_id') === $id
            ? 'reciprocal' : 'check'),
        'certificate_configured' => function_exists('masteriyo_is_certificate_enabled_for_course')
            && masteriyo_is_certificate_enabled_for_course($id)
            && $certificate_id > 0 && get_post_type($certificate_id) === 'mto-certificate'
            && get_post_status($certificate_id) === 'publish',
    ];
}

$page = get_page_by_path('programme/mentorklas', OBJECT, ['page']);
$collection = ['status' => $page ? $page->post_status : 'absent'];
if ($page) {
    $collection['guest_access'] = (bool) pmpro_has_membership_access($page->ID);
    $collection['linked_courses'] = $collection['other_resources'] = 0;
    foreach (get_field('programme_resources', $page->ID, false) ?: [] as $resource) {
        ++$collection[get_post_type($resource) === 'mto-course' ? 'linked_courses' : 'other_resources'];
    }
}
WP_CLI::line(wp_json_encode(['courses' => $rows, 'mentorklas' => $collection]));
