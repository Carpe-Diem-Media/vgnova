<?php
// ACF taxonomy selectors save native term relationships, but cannot restrict
// a season to the series chosen in the same submission.
add_filter('acf/validate_value/key=field_vg_broadcast_season', static function ($valid, $season) {
    if ($valid !== true || !$season) {
        return $valid;
    }
    $series = (int) ($_POST['acf']['field_vg_broadcast_series'] ?? 0);
    return $series && $series === (int) get_term_meta((int) $season, 'season_series', true)
        ? true : 'Choose a season belonging to this series.';
}, 10, 2);

add_filter('acf/validate_value/key=field_vg_season_series', static function ($valid, $series) {
    $id = (int) ($_POST['tag_ID'] ?? 0);
    if ($valid !== true || !$id || (int) get_term_meta($id, 'season_series', true) === (int) $series) {
        return $valid;
    }
    return get_objects_in_term($id, 'broadcast_season')
        ? 'Move the episodes before changing this season’s series.' : true;
}, 10, 2);

add_filter('acf/validate_value/key=field_vg_broadcast_podcast_source', static function ($valid, $source) {
    if ($valid === true && $source && (int) $source === (int) ($_POST['post_ID'] ?? 0)) {
        return 'Choose a different source or select the audio edition of this episode.';
    }
    return $valid;
}, 10, 2);

// A series has one home directory. Its episodes can also appear in the other
// directory. Podcast origin and audio are required only for podcast editions.
function vg_broadcast_error(int $id, ?array $fields = null): string
{
    $selected = [];
    foreach (['series', 'season', 'channel', 'type'] as $key) {
        $taxonomy = 'broadcast_' . $key;
        $ids = $fields === null
            ? wp_get_object_terms($id, $taxonomy, ['fields' => 'ids'])
            : (array) ($fields['field_vg_' . $taxonomy] ?? []);
        if (is_wp_error($ids)) {
            return 'Could not read episode classifications.';
        }
        $selected[$key] = [];
        foreach (array_filter($ids) as $term_id) {
            $term = get_term((int) $term_id, $taxonomy);
            if (!$term || is_wp_error($term)) {
                return 'Choose valid episode classifications.';
            }
            $selected[$key][] = $term;
        }
    }
    if (count($selected['series']) !== 1 || count($selected['season']) > 1) {
        return 'Choose one series and at most one season.';
    }
    $series = $selected['series'][0]->term_id;
    $season = $selected['season'][0] ?? null;
    if ($season && (int) get_term_meta($season->term_id, 'season_series', true) !== $series) {
        return 'Choose a season belonging to this series.';
    }
    $channels = wp_list_pluck($selected['channel'], 'slug');
    if (!in_array(get_term_meta($series, 'series_channel', true), $channels, true)) {
        return 'Include the home channel of this series.';
    }
    $formats = wp_list_pluck($selected['type'], 'slug');
    if (!$formats) {
        return 'Choose an episode format.';
    }
    $origin = $fields === null ? get_field('broadcast_podcast_origin', $id, false)
        : ($fields['field_vg_broadcast_podcast_origin'] ?? '');
    if (!in_array('podsendings', $channels, true)) {
        return $origin ? 'Include Podsendings or clear the podcast origin.' : '';
    }
    if (!in_array('audio', $formats, true) || !in_array($origin, ['independent', 'same_episode', 'derived'], true)) {
        return 'Choose Audio and a podcast origin for Podsendings.';
    }
    if ($origin === 'same_episode' && !in_array('live', $channels, true)) {
        return 'Select both channels for the audio edition of a live broadcast.';
    }
    if ($origin === 'derived') {
        $source = (int) ($fields === null ? get_field('broadcast_podcast_source', $id, false)
            : ($fields['field_vg_broadcast_podcast_source'] ?? 0));
        if (!$source || $source === $id || !in_array(get_post_status($source), ['publish', 'draft', 'private'], true)) {
            return 'Choose a different original record for this adaptation.';
        }
    }
    return '';
}

add_action('acf/validate_save_post', static function () {
    $fields = $_POST['acf'] ?? [];
    if (!isset($fields['field_vg_broadcast_series']) || acf_get_validation_errors()) {
        return;
    }
    $error = vg_broadcast_error((int) ($_POST['post_ID'] ?? 0), $fields);
    if ($error) {
        acf_add_validation_error('', $error);
    }
}, 20);

// Block editor REST publication precedes the ACF metabox save. Give the
// editor a recoverable error if the saved draft is still incomplete.
add_filter('rest_pre_insert_uitsending', static function ($post, $request) {
    if (!is_wp_error($post) && in_array($post->post_status ?? '', ['publish', 'future'], true)) {
        $error = vg_broadcast_error((int) $request->get_param('id'));
        if ($error) {
            return new WP_Error('vg_episode_incomplete', $error . ' Save the corrected draft first.', ['status' => 400]);
        }
    }
    return $post;
}, 10, 2);

// Quick Edit does not send the metabox. Never use another post's submitted
// fields to approve this episode.
add_filter('wp_insert_post_data', static function ($data, $input) {
    if ($data['post_type'] !== 'uitsending' || !in_array($data['post_status'], ['publish', 'future'], true)) {
        return $data;
    }
    $id = (int) ($input['ID'] ?? 0);
    $fields = null;
    if ($id && (int) ($_POST['post_ID'] ?? 0) === $id && isset($_POST['acf']['field_vg_broadcast_series'])
        && wp_verify_nonce($_POST['_acf_nonce'] ?? '', 'post')) {
        $fields = $_POST['acf'];
    }
    if (vg_broadcast_error($id, $fields)) {
        $data['post_status'] = 'draft';
    }
    return $data;
}, 20, 2);

add_filter('voelgoed/platform_core/future_post_can_publish', static function ($allowed, $id, $post) {
    return $allowed === true && $post->post_type === 'uitsending' ? vg_broadcast_error($id) === '' : $allowed;
}, 20, 3);

function vg_broadcast_term_in_use(int $id, string $taxonomy): bool
{
    if (get_objects_in_term($id, $taxonomy)) {
        return true;
    }
    return $taxonomy === 'broadcast_series' && (bool) get_terms([
        'taxonomy' => 'broadcast_season', 'hide_empty' => false, 'fields' => 'ids',
        'meta_key' => 'season_series', 'meta_value' => $id, 'number' => 1,
    ]);
}

add_filter('acf/validate_value/key=field_vg_series_channel', static function ($valid, $channel) {
    $id = (int) ($_POST['tag_ID'] ?? 0);
    if ($valid === true && $id && get_term_meta($id, 'series_channel', true) !== $channel
        && get_objects_in_term($id, 'broadcast_series')) {
        return 'Move the episodes before changing the series channel.';
    }
    return $valid;
}, 10, 2);

// Channel and format slugs select Bricks loops. Their names also control
// badges and back links. Keep the two vocabularies fixed.
add_filter('pre_insert_term', static function ($name, $taxonomy) {
    if (in_array($taxonomy, ['broadcast_channel', 'broadcast_type'], true)) {
        return new WP_Error('vg_fixed_terms', 'Channels and formats are managed by the site.');
    }
    return $name;
}, 10, 2);

add_filter('wp_update_term_data', static function ($data, $id, $taxonomy) {
    if (in_array($taxonomy, ['broadcast_channel', 'broadcast_type'], true)) {
        $term = get_term($id, $taxonomy);
        if ($term->slug !== $data['slug'] || $term->name !== $data['name']) {
            wp_die('Channels and formats cannot be renamed.', '', ['response' => 409]);
        }
    }
    return $data;
}, 10, 3);

add_action('pre_delete_term', static function ($id, $taxonomy) {
    if (in_array($taxonomy, ['broadcast_channel', 'broadcast_type'], true)
        || (in_array($taxonomy, ['broadcast_series', 'broadcast_season'], true) && vg_broadcast_term_in_use($id, $taxonomy))) {
        wp_die('This classification is fixed or still in use.', '', ['response' => 409]);
    }
}, 10, 2);

// WordPress gives one rewrite base to an entire taxonomy. Both hubs share
// one series taxonomy and Bricks template, with a distinct podcast path.
add_action('init', static function () {
    add_rewrite_rule('^podsendings/([^/]+)/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$', 'index.php?broadcast_series=$matches[1]&feed=$matches[2]', 'top');
    add_rewrite_rule('^podsendings/([^/]+)/page/([0-9]+)/?$', 'index.php?broadcast_series=$matches[1]&paged=$matches[2]', 'top');
    add_rewrite_rule('^podsendings/([^/]+)/?$', 'index.php?broadcast_series=$matches[1]', 'top');
});

add_filter('term_link', static function ($url, $term) {
    if ($term->taxonomy === 'broadcast_series' && get_term_meta($term->term_id, 'series_channel', true) === 'podsendings') {
        return home_url(user_trailingslashit('podsendings/' . $term->slug));
    }
    return $url;
}, 10, 2);

function vg_broadcast_redirect(string $target): void
{
    $query = wp_unslash($_SERVER['QUERY_STRING'] ?? '');
    wp_safe_redirect($query === '' ? $target : $target . '?' . $query, 301);
    exit;
}

// The native taxonomy base also matches podcast slugs. Keep one public URL.
add_action('template_redirect', static function () {
    global $wp;
    if (is_404() && in_array($wp->request, ['20-twintig', 'voelgoed-live/reeks/20-twintig'], true)) {
        vg_broadcast_redirect(home_url('/voelgoed-live/reeks/twintig20/'));
    }
    if (!is_tax('broadcast_series') || is_feed() || is_preview()) {
        return;
    }
    $term = get_queried_object();
    $podcast = get_term_meta($term->term_id, 'series_channel', true) === 'podsendings';
    if (($podcast && str_starts_with($wp->request, 'voelgoed-live/reeks/'))
        || (!$podcast && str_starts_with($wp->request, 'podsendings/'))) {
        $target = get_term_link($term);
        $page = (int) get_query_var('paged');
        if ($page > 1) {
            $target = trailingslashit($target) . user_trailingslashit("page/$page");
        }
        vg_broadcast_redirect($target);
    }
});
