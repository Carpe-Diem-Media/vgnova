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

// The native taxonomy base also matches podcast slugs. Keep one public URL.
add_action('template_redirect', static function () {
    global $wp;
    if (is_404() && in_array($wp->request, ['20-twintig', 'voelgoed-live/reeks/20-twintig'], true)) {
        wp_safe_redirect(home_url('/voelgoed-live/reeks/twintig20/'), 301);
        exit;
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
        wp_safe_redirect($target, 301);
        exit;
    }
});
