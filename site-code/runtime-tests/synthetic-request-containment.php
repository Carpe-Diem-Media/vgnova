<?php
/**
 * Source-only MU-phase helper for separately authorised synthetic requests.
 * Define VGN_SYNTHETIC_REQUEST as true in trusted pre-bootstrap code for that
 * request. This file does not install itself or propagate to other requests.
 */
declare(strict_types=1);

if (! defined('VGN_SYNTHETIC_REQUEST') || VGN_SYNTHETIC_REQUEST !== true) {
    return;
}

if (! defined('ABSPATH')
    || ABSPATH !== '/home/jcschoeman96/Local Sites/voelgoed-novamira/app/public/'
    || ! defined('DB_NAME') || DB_NAME !== 'local'
    || ! defined('DB_HOST') || DB_HOST !== 'localhost'
    || wp_get_environment_type() !== 'local'
    || get_option('home') !== 'http://localhost:10039'
    || get_option('siteurl') !== 'http://localhost:10039'
) {
    throw new RuntimeException('Synthetic request containment refused: wrong local target.');
}

// Returning false reports that mail was not sent, including through FluentSMTP.
add_filter('pre_wp_mail', static fn () => false, PHP_INT_MAX);
add_filter('pre_http_request', static fn () => new WP_Error(
    'vgn_synthetic_http_blocked',
    'HTTP is disabled for this synthetic request.'
), PHP_INT_MAX);
add_filter('woocommerce_webhook_should_deliver', static fn () => false, PHP_INT_MAX);
// Avoid both normal and alternate cron spawning without changing scheduled jobs.
add_filter('pre_get_ready_cron_jobs', static fn () => [], PHP_INT_MAX);
// The runner takes a shared lock before its allow filter. Detach this request's
// shutdown callback before it can delay an unrelated worker.
add_action('action_scheduler_init', static function () {
    ActionScheduler::runner()->unhook_dispatch_async_request();
});
