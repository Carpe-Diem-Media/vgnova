<?php
// WordPress schedules before ACF persists the submitted edit. Check both the
// effective submission and the saved values used by public queries.
function vg_competition_complete(int $id, array $submitted = []): bool
{
    if (!$id || !function_exists('get_field')) {
        return false;
    }
    $values = [];
    foreach (['start', 'end', 'prize', 'rules', 'version', 'selection', 'entry_mode', 'channels'] as $name) {
        $key = 'field_vg_competition_' . $name;
        $value = array_key_exists($key, $submitted) ? $submitted[$key] : get_field('competition_' . $name, $id, false);
        if ($name === 'channels' ? !is_array($value) || !array_filter($value) : !is_string($value) || trim($value) === '') {
            return false;
        }
        $values[$name] = $value;
    }
    foreach (['start', 'end'] as $boundary) {
        $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $values[$boundary]);
        if (!$date || $date->format('Y-m-d H:i:s') !== $values[$boundary]) {
            return false;
        }
    }
    return $values['end'] > $values['start'];
}

/** One published kompetisie is one edition. No entry or winner processing. */
function vg_competition_stage(int $id): string
{
    if (get_post_status($id) !== 'publish' || !vg_competition_complete($id)) {
        return 'draft';
    }
    $start = get_field('competition_start', $id, false);
    $end = get_field('competition_end', $id, false);
    $now = current_time('mysql');
    if ($now < $start) {
        return 'upcoming';
    }
    if ($now < $end) {
        return 'open';
    }
    return get_field('competition_release', $id) && trim((string) get_field('competition_result', $id))
        ? 'result' : 'closed';
}

function vg_competition_public(int $id): bool
{
    $post = get_post($id);
    if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' ||
        !is_post_publicly_viewable($post) || !function_exists('pmpro_has_membership_access') ||
        !pmpro_has_membership_access($id)) {
        return false;
    }
    if ($post->post_type === 'product') {
        $product = function_exists('wc_get_product') ? wc_get_product($id) : false;
        return $product && $product->is_visible();
    }
    return $post->post_type === 'kompetisie' && vg_competition_stage($id) !== 'draft';
}

// Save a complete draft before publishing. Entry records stay internal until VGN-68.
add_filter('wp_insert_post_data', static function ($data, $input) {
    if (!in_array($data['post_status'], ['publish', 'future'], true)) {
        return $data;
    }
    if ($data['post_type'] === 'kompetisie_entry') {
        $data['post_status'] = 'draft';
    }
    if ($data['post_type'] !== 'kompetisie') {
        return $data;
    }
    $id = (int) ($input['ID'] ?? 0);
    $submitted = is_array($_POST['acf'] ?? null) ? $_POST['acf'] : [];
    if (!vg_competition_complete($id) || ($submitted && !vg_competition_complete($id, $submitted))) {
        $data['post_status'] = 'draft';
    }
    return $data;
}, 20, 2);

// Scheduled publication bypasses wp_insert_post_data. Check the persisted fields again.
add_filter('voelgoed/platform_core/future_post_can_publish', static function ($allowed, $id, $post) {
    if ($allowed !== true || $post->post_type !== 'kompetisie') {
        return $allowed;
    }
    return vg_competition_complete($id);
}, 20, 3);

add_filter('acf/validate_value/key=field_vg_competition_end', static function ($valid, $value) {
    $start = $_POST['acf']['field_vg_competition_start'] ?? '';
    return $valid === true && $start && $value <= $start ? 'Die sluitingstyd moet ná die opening wees.' : $valid;
}, 10, 2);

function vg_competition_forms(): array
{
    $choices = [];
    if (class_exists(\FluentForm\App\Models\Form::class)) {
        foreach (\FluentForm\App\Models\Form::select(['id', 'title'])->get() as $form) {
            if (\FluentForm\App\Modules\Acl\Acl::hasPermission('fluentform_forms_manager', $form->id)) {
                $choices[$form->id] = $form->title;
            }
        }
    }
    return $choices;
}

add_filter('acf/prepare_field/key=field_vg_competition_form', static function ($field) {
    $field['choices'] = vg_competition_forms();
    return $field['choices'] ? $field : false;
});

add_filter('acf/pre_update_value', static function ($check, $value, $id, $field) {
    if (($field['key'] ?? '') !== 'field_vg_competition_form') {
        return $check;
    }
    $forms = vg_competition_forms();
    if (!$forms || ($value && (!is_scalar($value) || !isset($forms[$value])))) {
        return false;
    }
    $old = get_field('competition_form', $id, false);
    // Preserve out-of-scope forms but allow a deleted reference to be replaced.
    return $old && !isset($forms[$old]) && \FluentForm\App\Models\Form::find($old) ? false : $check;
}, 10, 4);

add_action('template_redirect', static function () {
    if (is_singular('kompetisie') && !vg_competition_public(get_queried_object_id())
        && !(is_preview() && current_user_can('edit_post', get_queried_object_id()))) {
        $GLOBALS['wp_query']->set_404();
        status_header(404);
        nocache_headers();
    }
});

// The native archive query can include password-protected and provider-restricted editions.
add_filter('bricks/element/render', static function ($render, $element) {
    return $element->id === 'vgcolo' && \Bricks\Query::is_looping('vgcolo')
        ? $render && vg_competition_public(get_the_ID()) : $render;
}, 10, 2);

add_filter('bricks/posts/query_vars', static function ($query, $settings, $element) {
    $fields = ['v89vip' => 'campaign_vip', 'v89off' => 'campaign_offers',
        'v89cmp' => 'campaign_editions', 'v89pro' => 'competition_products'];
    if (!isset($fields[$element])) {
        return $query;
    }
    $id = get_queried_object_id();
    $ids = [];
    if (function_exists('get_field') && ($element === 'v89pro' || get_field('campaign_enabled', $id))) {
        $ids = get_field($fields[$element], $id) ?: [];
        if ($element === 'v89pro' && !in_array('product', get_field('competition_channels', $id) ?: [], true)) {
            $ids = [];
        }
        if ($element === 'v89off') {
            // The edition owns the qualifying product. Show it once alongside other offers.
            foreach (get_field('campaign_editions', $id) ?: [] as $edition) {
                if (vg_competition_public($edition) && in_array('product', get_field('competition_channels', $edition) ?: [], true)) {
                    $ids = array_merge($ids, get_field('competition_products', $edition) ?: []);
                }
            }
            $ids = array_unique($ids);
            $ids = array_diff($ids, get_field('campaign_vip', $id) ?: []);
        }
    }
    $query['post__in'] = array_values(array_filter($ids, 'vg_competition_public')) ?: [0];
    $query['orderby'] = 'post__in';
    return $query;
}, 10, 3);

function vg_competition_labels($text, $post)
{
    if (!is_string($text) || !str_contains($text, '{vg_comp_') || !($post instanceof WP_Post)) {
        return $text;
    }
    $id = $post->ID;
    if ($post->post_type === 'product') {
        $product = function_exists('wc_get_product') ? wc_get_product($id) : false;
        $label = 'Nie beskikbaar nie';
        if ($product && !$product->is_in_stock()) {
            $label = 'Uitverkoop';
        } elseif ($product && $product->is_purchasable()) {
            $label = 'Beskikbaar';
        }
        return str_replace('{vg_comp_stock}', $label, $text);
    }
    if ($post->post_type === 'page') {
        $link = get_field('campaign_booking', $id);
        return str_replace('{vg_comp_booking}', esc_html(($link['title'] ?? '') ?: 'Bespreek direk'), $text);
    }
    $stage = vg_competition_stage($id);
    $labels = ['draft' => 'Konsep', 'upcoming' => 'Binnekort', 'open' => 'Inskrywings oop',
        'closed' => 'Inskrywings gesluit', 'result' => 'Uitslag bekend'];
    $result = $stage === 'result' ? esc_html(get_field('competition_result', $id)) : '';
    return strtr($text, ['{vg_comp_stage}' => $labels[$stage], '{vg_comp_result}' => $result]);
}
add_filter('bricks/dynamic_data/render_content', 'vg_competition_labels', 10, 2);
add_filter('bricks/dynamic_data/render_tag', 'vg_competition_labels', 11, 2);
