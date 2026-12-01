<?php
declare(strict_types=1);

/** Seed an approved vocabulary without changing relationships or existing terms. */
function vg_seed_closed_taxonomy(string $taxonomy, array $approved_terms): array
{
    if (! taxonomy_exists($taxonomy)) {
        throw new RuntimeException("The ACF-owned $taxonomy taxonomy is not registered.");
    }

    $current_terms = get_terms([
        'taxonomy' => $taxonomy,
        'hide_empty' => false,
    ]);
    if (is_wp_error($current_terms)) {
        throw new RuntimeException("Could not read $taxonomy terms: " . $current_terms->get_error_message());
    }

    $seen = [];
    foreach ($current_terms as $current_term) {
        if (isset($seen[$current_term->slug])) {
            throw new RuntimeException("Duplicate $taxonomy slug: {$current_term->slug}. No terms were changed.");
        }
        $seen[$current_term->slug] = true;
        if (! isset($approved_terms[$current_term->slug])) {
            throw new RuntimeException(sprintf(
                'Unexpected %s term "%s" (%s) exists. No terms were changed.',
                $taxonomy,
                $current_term->name,
                $current_term->slug
            ));
        }

        if ($current_term->name !== $approved_terms[$current_term->slug] || (int) ($current_term->parent ?? 0) !== 0) {
            throw new RuntimeException(sprintf(
                'The %s slug "%s" has unexpected properties (name "%s"). No terms were changed.',
                $taxonomy,
                $current_term->slug,
                $current_term->name
            ));
        }
    }

    foreach ($approved_terms as $slug => $name) {
        $term_by_slug = get_term_by('slug', $slug, $taxonomy);
        $term_by_name = get_term_by('name', $name, $taxonomy);

        if ($term_by_slug) {
            if (
                $term_by_slug->taxonomy !== $taxonomy
                || $term_by_slug->slug !== $slug
                || $term_by_slug->name !== $name
                || ($term_by_name && $term_by_name->term_id !== $term_by_slug->term_id)
            ) {
                throw new RuntimeException(sprintf(
                    'The %s term "%s" conflicts with the approved definition. No terms were changed.',
                $taxonomy,
                    $slug
                ));
            }

            continue;
        }

        if ($term_by_name) {
            throw new RuntimeException(sprintf(
                'The %s name "%s" already exists with slug "%s". No terms were changed.',
                $taxonomy,
                $name,
                $term_by_name->slug
            ));
        }
    }

    $created = [];
    $existing = [];

    foreach ($approved_terms as $slug => $name) {
        $term = get_term_by('slug', $slug, $taxonomy);
        if ($term) {
            $existing[] = $slug;
            continue;
        }

        $inserted = wp_insert_term($name, $taxonomy, ['slug' => $slug]);
        if (is_wp_error($inserted)) {
            throw new RuntimeException(sprintf(
                'Could not create %s term "%s": %s',
                $taxonomy,
                $slug,
                $inserted->get_error_message()
            ));
        }

        $created_term = get_term_by('slug', $slug, $taxonomy);
        if (
            !$created_term || $created_term->taxonomy !== $taxonomy || $created_term->name !== $name
            || $created_term->slug !== $slug || (int) ($created_term->parent ?? 0) !== 0
        ) {
            throw new RuntimeException(sprintf(
                'The created %s term "%s" did not retain its approved name and slug.',
                $taxonomy,
                $slug
            ));
        }

        $created[] = $slug;
    }

    return [
        'created' => $created,
        'existing' => $existing,
    ];
}
