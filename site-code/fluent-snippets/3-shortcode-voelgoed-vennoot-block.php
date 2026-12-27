<?php
if (! function_exists('vg_get_acf_raw_value')) {
    function vg_get_acf_raw_value($field_name, $target) {
        if (! function_exists('get_field')) {
            return null;
        }

        return get_field($field_name, $target, false);
    }
}

if (! function_exists('vg_normalize_id_list')) {
    function vg_normalize_id_list($value) {
        if (empty($value)) {
            return [];
        }

        if (is_object($value) && isset($value->ID)) {
            return [(int) $value->ID];
        }

        if (is_object($value) && isset($value->term_id)) {
            return [(int) $value->term_id];
        }

        if (! is_array($value)) {
            return [(int) $value];
        }

        $ids = [];
        foreach ($value as $item) {
            if (is_object($item) && isset($item->ID)) {
                $ids[] = (int) $item->ID;
            } elseif (is_object($item) && isset($item->term_id)) {
                $ids[] = (int) $item->term_id;
            } elseif (is_numeric($item)) {
                $ids[] = (int) $item;
            }
        }

        return array_values(array_filter(array_unique($ids)));
    }
}

if (! function_exists('vg_get_active_vennote_by_category_terms')) {
    function vg_get_active_vennote_by_category_terms($term_ids) {
        $term_ids = vg_normalize_id_list($term_ids);

        if (empty($term_ids)) {
            return [];
        }

        $query = new WP_Query([
            'post_type' => 'vennoot',
            'post_status' => 'publish',
            'posts_per_page' => 3,
            'fields' => 'ids',
            'orderby' => 'title',
            'order' => 'ASC',
            'tax_query' => [
                [
                    'taxonomy' => 'vennoot_kategorie',
                    'field' => 'term_id',
                    'terms' => $term_ids,
                ],
            ],
            'meta_query' => [
                'relation' => 'OR',
                [
                    'key' => 'vennoot_status',
                    'value' => 'active',
                    'compare' => '=',
                ],
                [
                    'key' => 'vennoot_status',
                    'compare' => 'NOT EXISTS',
                ],
            ],
            'no_found_rows' => true,
            'ignore_sticky_posts' => true,
        ]);

        return array_map('intval', $query->posts);
    }
}

if (! function_exists('vg_get_linked_vennoot_kategorie_for_content_category')) {
    function vg_get_linked_vennoot_kategorie_for_content_category($term_id) {
        $term_id = (int) $term_id;
        if ($term_id <= 0) {
            return [];
        }

        return vg_normalize_id_list(vg_get_acf_raw_value('linked_vennoot_kategorie', 'content_category_' . $term_id));
    }
}

if (! function_exists('vg_resolve_vennoot_ids')) {
    function vg_resolve_vennoot_ids($post_id = 0) {
        $post_id = (int) $post_id;

        if ($post_id > 0 && in_array(get_post_type($post_id), ['post', 'page'], true)) {
            if (vg_get_acf_raw_value('hide_vennoot_blok', $post_id)) {
                return [];
            }

            $manual = vg_normalize_id_list(vg_get_acf_raw_value('manual_vennoot', $post_id));
            if (! empty($manual)) {
                return array_slice($manual, 0, 1);
            }

            $assigned_terms = wp_get_object_terms($post_id, 'vennoot_kategorie', ['fields' => 'ids']);
            if (! is_wp_error($assigned_terms) && ! empty($assigned_terms)) {
                return vg_get_active_vennote_by_category_terms($assigned_terms);
            }
        }

        if (is_tax('content_category')) {
            $term = get_queried_object();
            if ($term instanceof WP_Term && $term->taxonomy === 'content_category') {
                $linked_terms = vg_get_linked_vennoot_kategorie_for_content_category($term->term_id);
                if (! empty($linked_terms)) {
                    return vg_get_active_vennote_by_category_terms($linked_terms);
                }
            }
        }

        return [];
    }
}

if (! function_exists('vg_enqueue_vennoot_block_styles')) {
    function vg_enqueue_vennoot_block_styles() {
        if (! wp_style_is('voelgoed-vennoot-block', 'registered')) {
            wp_register_style('voelgoed-vennoot-block', false, [], '1.0.0');
        }

        wp_enqueue_style('voelgoed-vennoot-block');

        if (defined('VG_VENNOOT_BLOCK_STYLES_ADDED')) {
            return;
        }

        define('VG_VENNOOT_BLOCK_STYLES_ADDED', true);

        wp_add_inline_style('voelgoed-vennoot-block', '
.c-vennoot-block {
  --vennoot-gap: var(--space-s);
  --vennoot-padding: var(--space-m);
  --vennoot-radius: var(--radius-m);
  --vennoot-bg: var(--base-ultra-light);
  --vennoot-border: var(--base-light);
  --vennoot-text: var(--base-dark);
  --vennoot-muted: var(--base);
  container-type: inline-size;
  container-name: vennoot-block;
  display: grid;
  gap: var(--vennoot-gap);
}
.c-vennoot-block__label {
  margin: 0;
  font-size: var(--text-s);
  color: var(--vennoot-muted);
}
.c-vennoot-block__items {
  display: grid;
  gap: var(--vennoot-gap);
}
.c-vennoot-block--banner .c-vennoot-block__items {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr));
}
.c-vennoot-block__item {
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: center;
  gap: var(--vennoot-gap);
  padding: var(--vennoot-padding);
  color: var(--vennoot-text);
  background: var(--vennoot-bg);
  border: 1px solid var(--vennoot-border);
  border-radius: var(--vennoot-radius);
}
.c-vennoot-block__logo {
  width: clamp(4rem, 10cqi, 7rem);
  max-height: 4rem;
  object-fit: contain;
}
.c-vennoot-block__content {
  display: grid;
  gap: var(--space-xs);
}
.c-vennoot-block__name,
.c-vennoot-block__description {
  margin: 0;
}
.c-vennoot-block__name {
  font-size: var(--text-l);
  font-weight: 700;
  line-height: 1.15;
}
.c-vennoot-block__description {
  color: var(--vennoot-muted);
  font-size: var(--text-s);
}
.c-vennoot-block__button {
  justify-self: start;
  display: inline-flex;
  align-items: center;
  padding: var(--space-xs) var(--space-s);
  color: var(--white);
  background: var(--primary);
  border-radius: var(--radius-s);
  text-decoration: none;
  font-size: var(--text-s);
  font-weight: 700;
}
.c-vennoot-block__button:focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 2px;
}
.c-vennoot-block--sidebar .c-vennoot-block__item,
.c-vennoot-block--inline .c-vennoot-block__item {
  grid-template-columns: 1fr;
  align-items: start;
}
@container vennoot-block (max-width: 34rem) {
  .c-vennoot-block__item {
    grid-template-columns: 1fr;
    align-items: start;
  }
}
        ');
    }
}

if (! function_exists('vg_render_vennoot_block')) {
    function vg_render_vennoot_block($vennoot_ids, $layout = 'banner') {
        $vennoot_ids = array_values(array_filter(array_map('intval', (array) $vennoot_ids)));
        // Apply identity withdrawal after selection so a hidden override cannot trigger a fallback.
        $vennoot_ids = array_filter($vennoot_ids, static function ($id) {
            $partner = get_post($id);
            return $partner instanceof WP_Post && $partner->post_type === 'vennoot'
                && $partner->post_status === 'publish' && $partner->post_password === '';
        });
        if (empty($vennoot_ids)) {
            return '';
        }

        $allowed_layouts = ['banner', 'sidebar', 'inline'];
        $layout = in_array($layout, $allowed_layouts, true) ? $layout : 'banner';

        vg_enqueue_vennoot_block_styles();

        ob_start();
        ?>
        <aside class="c-vennoot-block c-vennoot-block--<?php echo esc_attr($layout); ?>" aria-label="Vennote">
            <p class="c-vennoot-block__label"><?php echo esc_html__('In samewerking met...', 'voelgoed'); ?></p>
            <div class="c-vennoot-block__items">
                <?php foreach ($vennoot_ids as $vennoot_id) :
                    $title = get_the_title($vennoot_id);
                    $description = vg_get_acf_raw_value('vennoot_short_description', $vennoot_id);
                    $description = $description ?: get_the_excerpt($vennoot_id);
                    $url = vg_get_acf_raw_value('vennoot_url', $vennoot_id);
                    $logo_id = (int) vg_get_acf_raw_value('vennoot_logo', $vennoot_id);
                    ?>
                    <article class="c-vennoot-block__item">
                        <?php if ($logo_id) : ?>
                            <div class="c-vennoot-block__media">
                                <?php echo wp_get_attachment_image($logo_id, 'medium', false, ['class' => 'c-vennoot-block__logo']); ?>
                            </div>
                        <?php endif; ?>
                        <div class="c-vennoot-block__content">
                            <?php if ($title) : ?>
                                <h3 class="c-vennoot-block__name"><?php echo esc_html($title); ?></h3>
                            <?php endif; ?>
                            <?php if ($description) : ?>
                                <p class="c-vennoot-block__description"><?php echo esc_html($description); ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if ($url) : ?>
                            <a class="c-vennoot-block__button" href="<?php echo esc_url($url); ?>"><?php echo esc_html__('Besoek vennoot', 'voelgoed'); ?></a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </aside>
        <?php
        return trim(ob_get_clean());
    }
}

if (! function_exists('vg_voelgoed_vennoot_block_shortcode')) {
    function vg_voelgoed_vennoot_block_shortcode($atts = []) {
        $atts = shortcode_atts([
            'layout' => 'banner',
        ], $atts, 'voelgoed_vennoot_block');

        $post_id = 0;
        if (is_singular(['post', 'page'])) {
            $post_id = (int) get_queried_object_id();
        } elseif (in_the_loop()) {
            $post_id = (int) get_the_ID();
        }

        return vg_render_vennoot_block(vg_resolve_vennoot_ids($post_id), sanitize_key($atts['layout']));
    }
}

add_shortcode('voelgoed_vennoot_block', 'vg_voelgoed_vennoot_block_shortcode');
