<?php
if (home_url() !== 'http://localhost:10039') return;

// Tickera stores Johannesburg wall time. Bricks' current_wp_date uses the site's UTC clock.
$calendar_clock = static function ($vars, $settings, $id) {
    if ($id !== 'evloop' || (array) ($vars['post_type'] ?? []) !== ['tc_events']) return $vars;

    $cutoff = [
        'key' => 'event_date_time',
        'value' => wp_date('Y-m-d H:i', null, new DateTimeZone('Africa/Johannesburg')),
        'compare' => '>',
        'type' => 'DATETIME',
    ];
    $first = $vars['meta_query'][0] ?? [];
    if (($first['key'] ?? '') === 'event_date_time' && ($first['type'] ?? '') === 'DATETIME'
        && ($first['compare'] ?? '') === '>=') {
        // Bricks merges facet counts by array key. Keep the cutoff separate from location index 0.
        unset($vars['meta_query'][0]);
        $vars['meta_query']['vg_upcoming'] = array_replace($first, $cutoff);
    } elseif (defined('REST_REQUEST') && REST_REQUEST && isset($first['vg_upcoming'])) {
        // Bricks restores the signed page snapshot at priority 999. Keep its filters and refresh the clock.
        $vars['meta_query'][0]['vg_upcoming'] = $cutoff;
    }
    return $vars;
};
// Set the cutoff before Bricks calculates counts and after it restores an AJAX snapshot.
add_filter('bricks/posts/query_vars', $calendar_clock, 10, 3);
add_filter('bricks/posts/query_vars', $calendar_clock, 1000, 3);
