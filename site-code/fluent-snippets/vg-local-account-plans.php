<?php
use Voelgoed\PlatformCore\Dashboard\DashboardRegistry;

if (home_url() !== 'http://localhost:10039' || is_admin()) return;

add_filter('bricks/query/prepare_query_vars_from_settings', static function ($settings, $element_id) {
    $view = match ($element_id) {
        'vmbrow' => 'membership',
        'vsbrow' => 'subscriptions',
        default => null,
    };
    if (!$view || !isset($settings['query']['arrayEditor'])) return $settings;

    $settings['query']['arrayItems'] = [];
    $membership = $view === 'membership';
    if (!is_page($membership ? 1156 : 1157) || !is_user_logged_in()
        || !defined('DONOTCACHEPAGE') || !DONOTCACHEPAGE || !class_exists(DashboardRegistry::class)) return $settings;

    static $registry;
    $registry ??= new DashboardRegistry();
    $card = $registry->card($view, get_current_user_id());
    if (empty($card['visible']) || $card['availability'] !== 'available') return $settings;

    foreach ($card['items'] as $item) {
        if ($membership) {
            $dates = [];
            if ($item['start_date'] !== '') $dates[] = 'Vanaf ' . $item['start_date'];
            if ($item['expiry_date'] !== '') $dates[] = 'Einddatum: ' . $item['expiry_date'];
            $settings['query']['arrayItems'][] = [
                'title' => esc_html($item['level_name']),
                'status' => esc_html($item['status_label']),
                'dates' => esc_html(implode(' · ', $dates)),
            ];
            continue;
        }

        // The provider may return a display placeholder when no payment is scheduled.
        $next = $item['next_payment_date'];
        $scheduled = $item['status'] === 'active' && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $next)
            && $next >= wp_date('Y-m-d');
        $settings['query']['arrayItems'][] = [
            'title' => esc_html($item['product_name'] ?: 'Subskripsie'),
            'status' => esc_html('#' . $item['subscription_id'] . ' · ' . $item['status_label']),
            'dates' => $scheduled ? 'Volgende betaling: ' . $next : '',
            'manage' => $item['actions']['manage']['url'] ?? '',
        ];
    }
    return $settings;
}, 10, 2);

// The WordPress page remains published even when its PMPro shortcode is unavailable.
add_filter('bricks/element/render', static function ($render, $element) {
    if ($element->id === 'vgs105' && is_page(1156) && !function_exists('pmpro_url')) return false;
    return $render;
}, 10, 2);
