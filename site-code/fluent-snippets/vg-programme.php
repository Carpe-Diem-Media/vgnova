<?php
/** Page hierarchy supplies identity. Bricks owns all public markup. */
function vg_programme_role(WP_Post $page): string
{
    if ($page->post_type !== 'page') {
        return '';
    }
    $root = get_page_by_path('programme', OBJECT, ['page']);
    if (!$root) {
        return '';
    }
    if ($page->ID === $root->ID) {
        return 'directory';
    }
    if ($page->post_parent === $root->ID) {
        return 'programme';
    }
    return $page->post_parent && wp_get_post_parent_id($page->post_parent) === $root->ID ? 'edition' : '';
}

add_filter('acf/location/rule_match/page_type', static function ($match, $rule, $screen, $group) {
    if ($rule['value'] !== 'vg_programme') {
        return $match;
    }
    $page = get_post($screen['post_id'] ?? 0);
    if (!$page || $page->post_type !== 'page') {
        return false;
    }
    $page = clone $page;
    $page->post_parent = (int) ($screen['page_parent'] ?? $page->post_parent);
    $role = vg_programme_role($page);
    return $role === 'edition' || ($role === 'programme' && $group['key'] === 'group_vg_programme_links');
}, 10, 4);

function vg_programme_can_link_email(): bool
{
    return current_user_can('edit_pages')
        && class_exists(\FluentCrm\App\Services\PermissionManager::class)
        && (\FluentCrm\App\Services\PermissionManager::currentUserCan('fcrm_read_emails')
            || \FluentCrm\App\Services\PermissionManager::currentUserCan('fcrm_manage_email_templates'));
}

add_filter('acf/prepare_field/key=field_vg_programme_communications', static function ($field) {
    if (!vg_programme_can_link_email()) {
        return false;
    }
    foreach (\FluentCrm\App\Models\Template::emailTemplates(['draft', 'publish'])->get(['ID', 'post_title']) as $template) {
        $field['choices'][$template->ID] = $template->post_title;
    }
    return $field;
});

function vg_programme_validate_email_links($valid, $value) {
    if (!vg_programme_can_link_email()) {
        return 'Jy het nie toegang tot e-possjablone nie.';
    }
    if (empty($value)) {
        return $valid;
    }
    $ids = wp_parse_id_list($value);
    if ($ids && count($ids) !== \FluentCrm\App\Models\Template::emailTemplates(['draft', 'publish'])->whereIn('ID', $ids)->count()) {
        return 'Kies ’n bestaande e-possjabloon.';
    }
    return $valid;
}

add_filter('acf/validate_value/key=field_vg_programme_communications', 'vg_programme_validate_email_links', 10, 2);
// ACF skips normal publish validation on draft saves.
add_filter('acf/pre_update_value', static function ($check, $value, $post_id, $field) {
    if (($field['key'] ?? '') === 'field_vg_programme_communications'
        && vg_programme_validate_email_links(true, $value) !== true) {
        return false;
    }
    return $check;
}, 10, 4);

add_filter('acf/validate_value/key=field_vg_programme_end', static function ($valid, $end) {
    $fields = $_POST['acf'] ?? [];
    $start = $fields['field_vg_programme_start'] ?? '';
    if ($valid === true && ($fields['field_vg_programme_schedule'] ?? '') === 'dated' && $start > $end) {
        return 'Die einddatum kan nie voor die begindatum wees nie.';
    }
    return $valid;
}, 10, 2);

add_filter('acf/validate_value/key=field_vg_programme_vote_close', static function ($valid, $end) {
    $start = $_POST['acf']['field_vg_programme_vote_open'] ?? '';
    if ($valid === true && ($start || $end) && (!$start || !$end || $start > $end)) {
        return 'Kies ’n geldige begin- en einddatum vir die stemming.';
    }
    return $valid;
}, 10, 2);

/** Inclusive site-local calendar days. A past edition remains a public record. */
function vg_programme_period(int $id): string
{
    if (!function_exists('get_field')) {
        return '';
    }
    $mode = get_field('programme_schedule', $id);
    if ($mode === 'evergreen') {
        return 'Deurlopend';
    }
    $start = get_field('programme_start', $id);
    $end = get_field('programme_end', $id);
    if ($mode !== 'dated' || !$start || !$end || $start > $end) {
        return '';
    }
    $today = current_time('Ymd');
    $label = $today < $start ? 'Binnekort' : ($today > $end ? 'Afgeloop' : 'Aan die gang');
    return $label . ' van ' . mysql2date('j M Y', $start) . ' tot ' . mysql2date('j M Y', $end);
}

function vg_programme_visible(int $id): bool
{
    $post = get_post($id);
    if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' ||
        !is_post_publicly_viewable($post) || !function_exists('pmpro_has_membership_access') ||
        !pmpro_has_membership_access($id)) {
        return false;
    }
    if ($post->post_type === 'mto-course') {
        $course = function_exists('masteriyo_get_course') ? masteriyo_get_course($id) : false;
        // Masteriyo 3.5.1 does not always hydrate the catalogue exclusion on its model.
        $terms = get_the_terms($id, 'course_visibility');
        return $course && $course->is_visible() && ($terms === false ||
            (is_array($terms) && !in_array('exclude-from-catalog', wp_list_pluck($terms, 'name'), true)));
    }
    if ($post->post_type === 'product') {
        $product = function_exists('wc_get_product') ? wc_get_product($id) : false;
        return $product && $product->is_visible();
    }
    if ($post->post_type !== 'page') {
        return true;
    }
    $role = vg_programme_role($post);
    if ($role === 'edition' && !vg_programme_period($id)) {
        return false;
    }
    return !$post->post_parent || vg_programme_visible($post->post_parent);
}

function vg_programme_private_response(): void
{
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
}

add_action('template_redirect', static function () {
    // Related cards depend on the current viewer, even when the episode is public.
    if (is_singular('uitsending')) {
        vg_programme_private_response();
        return;
    }
    if (!is_page()) {
        return;
    }
    $page = get_queried_object();
    $root = get_page_by_path('programme', OBJECT, ['page']);
    if (!$root || !($page instanceof WP_Post) ||
        ($page->ID !== $root->ID && !in_array($root->ID, get_post_ancestors($page), true))) {
        return;
    }
    // Applications and resources inherit access without becoming editorial editions.
    vg_programme_private_response();
    if (!(is_preview() && current_user_can('edit_post', $page->ID)) && !vg_programme_visible($page->ID)) {
        $GLOBALS['wp_query']->set_404();
        status_header(404);
    }
}, 1);

// Bricks' ACF loop keeps non-trashed IDs even after a linked post is withdrawn.
function vg_episode_related_ids($ids): array
{
    return array_values(array_filter((array) $ids, static function ($id) {
        if (!is_int($id) || $id <= 0) {
            return false;
        }
        $post = get_post($id);
        return $post && in_array($post->post_type, ['post', 'product', 'mto-course', 'tc_events'], true)
            && vg_programme_visible($id);
    }));
}

add_filter('bricks/element/render', static function ($render, $element) {
    if (!$render || $element->id !== 'sgrsec') {
        return $render;
    }
    return function_exists('get_field') &&
        vg_episode_related_ids(get_field('broadcast_related_content', get_queried_object_id())) !== [];
}, 10, 2);

add_filter('bricks/query/run', static function ($results, $query) {
    // Run after the native ACF provider and before Bricks sets up each card's post.
    return $query->element_id === 'sgrins' && $query->object_type === 'acf_broadcast_related_content'
        ? vg_episode_related_ids($results) : $results;
}, 20, 2);

add_filter('bricks/posts/query_vars', static function ($query, $settings, $element) {
    $fields = ['vgpplp' => 'people', 'vgprlp' => 'resources', 'vgpolp' => 'offers',
        'vgpchl' => 'challenge', 'vgpapp' => 'application', 'vgpfin' => 'finalists'];
    if ($element !== 'vgpidx' && !isset($fields[$element])) {
        return $query;
    }
    $page = get_queried_object();
    $ids = [];
    if ($page instanceof WP_Post && vg_programme_role($page) && function_exists('get_field')
        && (vg_programme_visible($page->ID) || ($page->post_status === 'draft' && is_preview()
            && current_user_can('edit_post', $page->ID)))) {
        if ($element === 'vgpidx' && vg_programme_role($page) !== 'edition') {
            $ids = get_posts(['post_type' => 'page', 'post_parent' => $page->ID, 'fields' => 'ids',
                'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC']);
        } elseif (isset($fields[$element])) {
            $ids = (array) (get_field('programme_' . $fields[$element], $page->ID) ?: []);
        }
    }
    // WP_Query treats an empty inclusion list as unrestricted.
    $query['post__in'] = array_values(array_filter($ids, 'vg_programme_visible')) ?: [0];
    $query['orderby'] = 'post__in';
    return $query;
}, 10, 3);

add_filter('bricks/terms/query_vars', static function ($query, $settings, $element) {
    if ($element === 'vgptop') {
        $topics = function_exists('get_field') ? get_field('programme_topics', get_queried_object_id()) : [];
        $query['include'] = $topics ?: [0];
    }
    return $query;
}, 10, 3);

function vg_programme_labels($text, $post)
{
    if (!is_string($text) || !str_contains($text, '{vg_programme_') || !($post instanceof WP_Post)) {
        return $text;
    }
    if (str_contains($text, '{vg_programme_index}')) {
        $label = vg_programme_role($post) === 'directory' ? 'Alle programme' : 'Uitgawes';
        $text = str_replace('{vg_programme_index}', $label, $text);
    }
    return str_replace('{vg_programme_period}', vg_programme_period($post->ID), $text);
}

add_filter('bricks/dynamic_data/render_content', 'vg_programme_labels', 10, 2);
add_filter('bricks/dynamic_data/render_tag', 'vg_programme_labels', 11, 2);
