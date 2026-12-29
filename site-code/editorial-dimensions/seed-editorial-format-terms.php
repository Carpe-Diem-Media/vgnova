<?php
declare(strict_types=1);

require_once __DIR__ . '/seed-closed-taxonomy.php';

/**
 * Seed the closed, approved editorial format vocabulary.
 *
 * Run with:
 * wp eval-file /path/to/seed-editorial-format-terms.php
 */
function vg_seed_editorial_format_terms(): array
{
    return vg_seed_closed_taxonomy('editorial_format', [
        'article' => 'Artikel',
        'video' => 'Video',
        'audio' => 'Oudio',
    ]);
}

if (defined('WP_CLI') && WP_CLI && ! defined('VG_EDITORIAL_DIMENSIONS_TESTING')) {
    try {
        vg_runtime_mutation_assert_session('vgnova-local-10039');
        $result = vg_seed_editorial_format_terms();
        \WP_CLI::success(sprintf(
            'Editorial format terms created: %s. Already present: %s.',
            $result['created'] ? implode(', ', $result['created']) : 'none',
            $result['existing'] ? implode(', ', $result['existing']) : 'none'
        ));
    } catch (Throwable $error) {
        \WP_CLI::error($error->getMessage());
    }
}
