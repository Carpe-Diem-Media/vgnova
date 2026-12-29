<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Taxonomy\CommercialContext;

require_once __DIR__ . '/seed-closed-taxonomy.php';

function vg_seed_commercial_context_terms(): array
{
    return vg_seed_closed_taxonomy(CommercialContext::TAXONOMY, CommercialContext::TERMS);
}

if (defined('WP_CLI') && WP_CLI && !defined('VG_EDITORIAL_DIMENSIONS_TESTING')) {
    try {
        vg_runtime_mutation_assert_session('vgnova-local-10039');
        $result = vg_seed_commercial_context_terms();
        \WP_CLI::success(sprintf(
            'Commercial terms created: %s. Already present: %s.',
            implode(', ', $result['created']) ?: 'none',
            implode(', ', $result['existing']) ?: 'none'
        ));
    } catch (Throwable $error) {
        \WP_CLI::error($error->getMessage());
    }
}
