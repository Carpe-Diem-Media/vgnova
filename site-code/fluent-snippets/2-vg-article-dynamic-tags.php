<?php

if (!function_exists('vg_article_get_post_id')) {
	function vg_article_get_post_id($post = null): int {
		if (is_numeric($post)) {
			return (int) $post;
		}
		if ($post instanceof WP_Post) {
			return (int) $post->ID;
		}
		return (int) get_the_ID();
	}
}

if (!function_exists('vg_article_get_first_content_category_term')) {
	function vg_article_get_first_content_category_term($post = null): ?WP_Term {
		$post_id = vg_article_get_post_id($post);
		if (!$post_id) {
			return null;
		}
		$terms = wp_get_post_terms($post_id, 'content_category', ['orderby' => 'term_order', 'order' => 'ASC']);
		if (is_wp_error($terms) || empty($terms)) {
			return null;
		}
		return $terms[0];
	}
}

if (!function_exists('vg_article_get_first_content_category_term_id')) {
	function vg_article_get_first_content_category_term_id($post = null): int {
		$term = vg_article_get_first_content_category_term($post);
		return $term ? (int) $term->term_id : 0;
	}
}

if (!function_exists('vg_article_get_featured_content_field_for_slug')) {
	function vg_article_get_featured_content_field_for_slug(string $slug): string {
		$map = [
			'nuwe-jy'     => 'featured_nuwe_jy',
			'geloof'      => 'featured_geloof',
			'self'        => 'featured_self',
			'werk-geld'   => 'featured_werk_geld',
			'ouerskap'    => 'featured_ouerskap',
			'huwelik'     => 'featured_huwelik',
			'mensstories' => 'featured_mensstories',
		];
		return $map[$slug] ?? '';
	}
}

/** Resolve only supported roots; malformed or cyclic ancestry fails closed. */
if (!function_exists('vg_article_topic_root')) {
	function vg_article_topic_root($term): string {
		$seen = [];
		while ($term instanceof WP_Term && $term->taxonomy === 'content_topic') {
			if (isset($seen[$term->term_id])) return '';
			$seen[$term->term_id] = true;
			if (!$term->parent) return vg_article_get_featured_content_field_for_slug((string) $term->slug) ? (string) $term->slug : '';
			$term = get_term((int) $term->parent, 'content_topic');
			if (is_wp_error($term)) return '';
		}
		return '';
	}
}

/** The queried page, never the current archive loop item, owns promotion context. */
if (!function_exists('vg_article_featured_context_field')) {
	function vg_article_featured_context_field(): string {
		if (!class_exists(\Voelgoed\PlatformCore\Taxonomy\ContentTopicRoles::class)) return '';
		if (is_tax('content_topic')) {
			return vg_article_get_featured_content_field_for_slug(vg_article_topic_root(get_queried_object()));
		}
		if (!is_singular('post')) return '';
		$id = (int) get_queried_object_id();
		$roles = new \Voelgoed\PlatformCore\Taxonomy\ContentTopicRoles();
		$primary = $roles->get_primary_topic($id);
		if (is_wp_error($primary)) return '';
		$topics = $roles->get_direct_topics($id);
		if (is_wp_error($topics)) return '';
		if ($primary !== null) return vg_article_get_featured_content_field_for_slug(vg_article_topic_root($primary));
		if (!$topics) {
			$legacy = vg_article_get_first_content_category_term($id);
			return $legacy ? vg_article_get_featured_content_field_for_slug((string) $legacy->slug) : '';
		}
		$roots = [];
		foreach ($topics as $topic) {
			$root = vg_article_topic_root($topic);
			if (!$root) return '';
			$roots[$root] = true;
		}
		return count($roots) === 1 ? vg_article_get_featured_content_field_for_slug((string) array_key_first($roots)) : '';
	}
}

if (!function_exists('vg_article_get_featured_content_post_id')) {
	function vg_article_get_featured_content_post_id($post = null): int {
		$field = vg_article_featured_context_field();
		if (!$field || !function_exists('get_field')) return 0;

		$featured = get_field($field, 'featured-content-manager');
		if ($featured instanceof WP_Post) {
			$featured = $featured->ID;
		}

		$featured_id = absint($featured);
		if (!$featured_id || get_post_status($featured_id) !== 'publish' || !in_array(get_post_type($featured_id), ['product', 'mto-course', 'tc_events'], true)) {
			return 0;
		}

		$target = get_post($featured_id);
		if (!$target instanceof WP_Post || $target->post_password !== '') return 0;
		return $featured_id;
	}
}

if (!function_exists('vg_article_get_category_promo_post_id')) {
	function vg_article_get_category_promo_post_id($post = null): int {
		return vg_article_get_featured_content_post_id($post);
	}
}

if (!function_exists('vg_article_get_featured_object_type_label')) {
	function vg_article_get_featured_object_type_label($post = null): string {
		$featured_id = vg_article_get_featured_content_post_id($post);
		switch ($featured_id ? get_post_type($featured_id) : '') {
			case 'tc_events':
				return 'Event';
			case 'mto-course':
				return 'Course';
			case 'product':
				return 'Product';
		}
		return '';
	}
}

if (!function_exists('vg_article_get_featured_object_cta_label')) {
	function vg_article_get_featured_object_cta_label($post = null): string {
		$featured_id = vg_article_get_featured_content_post_id($post);
		switch ($featured_id ? get_post_type($featured_id) : '') {
			case 'tc_events':
				return 'Registreer nou';
			case 'mto-course':
				return 'Skryf in';
			case 'product':
				return 'Koop nou';
		}
		return '';
	}
}

if (!function_exists('vg_article_get_lede')) {
	function vg_article_get_lede($post = null): string {
		$post_id = vg_article_get_post_id($post);
		if (!$post_id) {
			return '';
		}
		$lede = function_exists('get_field') ? get_field('article_lede', $post_id) : '';
		if (is_string($lede) && trim(wp_strip_all_tags($lede)) !== '') {
			return trim($lede);
		}
		$excerpt = get_post_field('post_excerpt', $post_id);
		return is_string($excerpt) ? trim($excerpt) : '';
	}
}

if (!function_exists('vg_article_resolve_dynamic_tag')) {
	function vg_article_resolve_dynamic_tag(string $tag, $post = null, string $context = 'text') {
		$post_id = vg_article_get_post_id($post);
		$tag     = trim($tag, '{}');
		switch ($tag) {
			case 'vg_article_lede':
				return vg_article_get_lede($post_id);
			case 'vg_featured_content_id':
			case 'vg_category_promo_id':
				return (string) vg_article_get_featured_content_post_id($post_id);
			case 'vg_has_featured_content':
			case 'vg_has_category_promo':
				return vg_article_get_featured_content_post_id($post_id) ? '1' : '';
			case 'vg_featured_content_type':
			case 'vg_category_promo_type':
				$featured_id = vg_article_get_featured_content_post_id($post_id);
				return $featured_id ? (string) get_post_type($featured_id) : '';
			case 'vg_featured_object_type_label':
				return vg_article_get_featured_object_type_label($post_id);
			case 'vg_featured_object_cta_label':
				return vg_article_get_featured_object_cta_label($post_id);
			case 'vg_article_read_time':
				$minutes = function_exists('get_field') ? get_field('article_read_time', $post_id) : '';
				return $minutes ? (string) (int) $minutes : '';
		}
		return null;
	}
}

add_filter('bricks/dynamic_tags_list', static function (array $tags): array {
	$group = 'Voelgoed';
	$add   = [
		['name' => '{vg_article_lede}', 'label' => 'VG Article lede', 'group' => $group],
		['name' => '{vg_featured_content_id}', 'label' => 'VG Featured content post ID', 'group' => $group],
		['name' => '{vg_has_featured_content}', 'label' => 'VG Has featured content', 'group' => $group],
		['name' => '{vg_featured_content_type}', 'label' => 'VG Featured content post type', 'group' => $group],
		['name' => '{vg_featured_object_type_label}', 'label' => 'VG Featured object type label', 'group' => $group],
		['name' => '{vg_featured_object_cta_label}', 'label' => 'VG Featured object CTA label', 'group' => $group],
		['name' => '{vg_article_read_time}', 'label' => 'VG Article read time (minutes)', 'group' => $group],
	];
	return array_merge($tags, $add);
});

add_filter('bricks/dynamic_data/render_tag', static function ($value, $post, $context) {
	if (!is_string($value)) {
		return $value;
	}
	$tag = trim($value, '{}');
	if (strpos($tag, 'vg_') !== 0) {
		return $value;
	}
	$resolved = vg_article_resolve_dynamic_tag($tag, $post, $context);
	return $resolved !== null ? $resolved : $value;
}, 11, 3);

add_filter('bricks/dynamic_data/render_content', static function ($content, $post, $context) {
	if (!is_string($content) || strpos($content, '{vg_') === false) {
		return $content;
	}

	return preg_replace_callback(
		'/\{(vg_[a-z0-9_]+)\}/',
		static function (array $matches) use ($post, $context) {
			$resolved = vg_article_resolve_dynamic_tag($matches[1], $post, $context);
			return $resolved !== null ? (string) $resolved : $matches[0];
		},
		$content
	);
}, 10, 3);

add_filter('body_class', static function (array $classes): array {
	if (!is_singular('post')) {
		return $classes;
	}
	$has_promo = (bool) vg_article_get_featured_content_post_id(get_queried_object_id());
	$classes[] = $has_promo ? 'vg-article--has-sidebar' : 'vg-article--no-sidebar';
	return $classes;
});

/**
 * Featured content query: Bricks cannot reliably map current category slug to an ACF option field.
 */
add_filter('bricks/query/prepare_query_vars_from_settings', static function (array $settings, string $element_id): array {
	$query = $settings['query'] ?? [];
	if (empty($query['vg_featured_content']) && empty($query['vg_category_promo'])) {
		return $settings;
	}

	$featured_id = vg_article_get_featured_content_post_id();

	$settings['query']['post__in']         = $featured_id ? [(string) $featured_id] : ['0'];
	$settings['query']['posts_per_page']   = 1;
	$settings['query']['post_type']        = ['product', 'tc_events', 'mto-course'];
	$settings['query']['orderby']          = 'post__in';
	$settings['query']['suppress_filters'] = false;

	return $settings;
}, 10, 2);

add_filter('bricks/frontend/render_element', static function (string $html, $element_instance): string {
	if (!is_singular('post') && !is_tax('content_topic')) {
		return $html;
	}

	$settings       = is_object($element_instance) ? ($element_instance->settings ?? []) : [];
	$global_classes = $settings['_cssGlobalClasses'] ?? [];
	if (!is_array($global_classes)) {
		return $html;
	}

	$hide_when_no_promo = ['2ov4lg', 'z6jxrh']; // desktop aside + mobile featured slot
	if (array_intersect($hide_when_no_promo, $global_classes) && !vg_article_get_featured_content_post_id()) {
		return '';
	}

	return $html;
}, 10, 2);
