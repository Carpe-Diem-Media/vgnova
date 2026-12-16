<?php
// Capture the published snippet's hooks without booting WordPress.
$mode = $argv[1];
define('REST_REQUEST', $mode === 'rest');
function home_url() { return $GLOBALS['mode'] === 'other-host' ? 'https://example.org' : 'http://localhost:10039'; }
function is_admin() { return $GLOBALS['mode'] === 'admin'; }
function wp_doing_ajax() { return $GLOBALS['mode'] === 'ajax'; }
function is_wc_endpoint_url() { return $GLOBALS['mode'] === 'endpoint'; }
function is_page() { return true; }
function wc_get_page_id($name) { return $name === 'checkout' ? 73 : 72; }
function get_queried_object_id() { return match ($GLOBALS['mode']) { 'cart' => 72, 'other' => 74, default => 73 }; }
function is_cart() { return get_queried_object_id() === 72; }
function is_checkout() { return get_queried_object_id() === 73; }
function wp_enqueue_script($handle) {}
function wp_json_encode($value) { return json_encode($value, JSON_THROW_ON_ERROR); }
function wp_add_inline_script($handle, $script, $position) {
    $GLOBALS['scripts'][] = [$handle, $position, $script];
}
function add_action($name, $callback, $priority = 10) {
    $GLOBALS['hooks'][$name][$priority][] = $callback;
}
function add_filter($name, $callback, $priority = 10) { add_action($name, $callback, $priority); }
require dirname(__DIR__) . '/10-local-afrikaans-frontend-labels.php';

add_action('wp_print_footer_scripts', function () {
    wp_add_inline_script('wc-settings', 'var wcSettings = window.fixture;', 'before');
}, 1);
foreach (['wp', 'wp_enqueue_scripts', 'wp_print_footer_scripts'] as $event) {
    $callbacks = $hooks[$event] ?? [];
    ksort($callbacks);
    foreach ($callbacks as $group) {
        foreach ($group as $callback) $callback();
    }
}
$data = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($hooks['tcwb_checkout_fields_script_data'][20] ?? [] as $filter) $data = $filter($data);
echo wp_json_encode([$scripts, $data]);
