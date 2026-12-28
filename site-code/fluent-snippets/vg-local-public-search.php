<?php
if (home_url() !== 'http://localhost:10039') return;

// Bricks searchform.php hardcodes "s", which makes WordPress resolve /soek/ as an archive.
add_filter('bricks/frontend/render_element', static function ($html, $element) {
    if ($element->name !== 'search' || ($element->settings['actionURL'] ?? '') !== '/soek/') return $html;
    $tags = new WP_HTML_Tag_Processor($html);
    while ($tags->next_tag('input')) {
        if ($tags->get_attribute('name') === 's') {
            $tags->set_attribute('name', 'vg_q');
            break;
        }
    }
    return $tags->get_updated_html();
}, 10, 2);

// Bricks' WP field filter replaces post_type. Intersect with the public search loop's scope.
add_filter('bricks/posts/query_vars', static function ($vars, $settings, $id) {
    if ($id === 'vsloop') {
        // Keep the old four-type scope until the page with its visibility exclusions is active.
        $vars['vg_public_search'] = (array) ($settings['query']['post_type'] ?? ['none']);
    }
    return $vars;
}, 99, 3);
add_action('pre_get_posts', static function ($query) {
    if (!$query->get('vg_public_search')) return;
    // wptexturize displays a spaced hyphen as an en dash. Match the stored title when pasted.
    $term = $query->get('s');
    if (is_string($term) && $term !== '') {
        $query->set('s', str_replace([' – ', '’', '‘'], [' - ', "'", "'"], $term));
    }
    $allowed = ['post', 'tc_events', 'mto-course', 'uitsending', 'person', 'product'];
    $types = array_values(array_intersect($allowed, $query->get('vg_public_search'), (array) $query->get('post_type')));
    if (!$types) $query->set('post__in', [0]);
    $query->set('post_type', $types ?: $allowed);
    $query->set('post_status', 'publish');
    $query->set('has_password', false);

    // Keep the staging-only test profile out of public discovery, as on /mense/.
    if (in_array('person', $types, true)) {
        $fixture = get_post(3002);
        if ($fixture && $fixture->post_type === 'person' && $fixture->post_name === 'vg-qa-4b-toetspersoon') {
            $query->set('post__not_in', array_values(array_unique(array_merge((array) $query->get('post__not_in'), [3002]))));
        }
    }
}, 99);

// Match copied apostrophes in both directions without changing core's keyword logic.
$searchColumn = static function ($column, $term) {
    return str_contains($term, "'") ? "REPLACE(REPLACE($column, '’', CHAR(39)), '‘', CHAR(39))" : $column;
};
add_filter('posts_search', static function ($sql, $query) use ($searchColumn) {
    global $wpdb;
    $term = $query->get('s');
    if (!$query->get('vg_public_search') || !is_string($term) || !str_contains($term, "'")) return $sql;
    // WordPress uses NOT LIKE for excluded terms and searches all three columns.
    $replace = [];
    foreach (['post_title', 'post_excerpt', 'post_content'] as $field) {
        $column = "$wpdb->posts.$field";
        $normalized = $searchColumn($column, $term);
        foreach (['LIKE', 'NOT LIKE'] as $operator) {
            $replace["($column $operator "] = "($normalized $operator ";
        }
    }
    return strtr($sql, $replace);
}, 10, 2);

// Promote exact titles before pagination. Keep Bricks' order for ties and explicit sorts.
add_filter('posts_orderby', static function ($order, $query) use ($searchColumn) {
    global $wpdb;
    $term = $query->get('s');
    if (!$query->get('vg_public_search') || $query->get('brx_sort_applied') || !is_string($term) || trim($term) === '') return $order;
    $exact = $wpdb->prepare('(' . $searchColumn($wpdb->posts . '.post_title', $term) . ' = %s) DESC', trim($term));
    return $order === '' ? $exact : $exact . ', ' . $order;
}, 20, 2);
unset($searchColumn);

// The Person selector uses Bricks' post ID control. Offer public profiles only.
add_filter('bricks/filter_element/populated_options', static function ($options, $element) {
    if ($element->id !== 'vspick' || ($element->settings['filterQueryId'] ?? '') !== 'vsloop') return $options;
    $options = [['value' => '', 'text' => 'Alle mense', 'is_placeholder' => true]];
    $people = get_posts([
        'post_type' => 'person', 'post_status' => 'publish', 'has_password' => false,
        'numberposts' => -1, 'orderby' => ['title' => 'ASC', 'ID' => 'ASC'], 'suppress_filters' => false,
    ]);
    foreach ($people as $person) {
        if ($person->ID === 3002 && $person->post_name === 'vg-qa-4b-toetspersoon') continue;
        $options[] = ['value' => (string) $person->ID, 'text' => esc_html($person->post_title)];
    }
    return $options;
}, 10, 2);

// Resolve the selected profile and its canonical credits before Bricks counts or paginates.
add_filter('bricks/query_filters/post_filter_query_vars', static function ($filters, $vars) {
    if (empty($vars['vg_public_search']) || !isset($filters['p'])) return $filters;
    $value = $filters['p'];
    unset($filters['p']);
    $id = (is_string($value) || is_int($value)) && (string) (int) $value === (string) $value ? (int) $value : 0;
    $person = $id > 0 ? get_post($id) : null;
    if (!$person || $person->post_type !== 'person' || $person->post_status !== 'publish'
        || $person->post_password !== '' || ($id === 3002 && $person->post_name === 'vg-qa-4b-toetspersoon')) {
        $filters['post__in'] = [0];
        return $filters;
    }
    // The reverse ACF fields contain IDs. Keep their native publication and topic
    // checks in the outer search query, together with all other result types.
    $ids = [$id];
    foreach ([
        'person_articles_primary_author', 'person_articles_additional_author',
        'person_articles_expert_contributor', 'person_articles_reviewed_by',
        'person_courses_lead_instructor', 'person_courses_additional_instructor', 'person_courses_expert',
    ] as $field) {
        foreach ((array) get_field($field, $id, false) as $target) {
            if ((int) $target > 0) $ids[] = (int) $target;
        }
    }
    $episodes = get_posts([
        'post_type' => 'uitsending', 'post_status' => 'publish', 'has_password' => false,
        'fields' => 'ids', 'numberposts' => -1, 'suppress_filters' => false,
        'meta_query' => [
            'relation' => 'OR',
            ['key' => 'broadcast_hosts', 'compare' => 'LIKE', 'value' => '"' . $id . '"'],
            ['key' => 'broadcast_guests', 'compare' => 'LIKE', 'value' => '"' . $id . '"'],
        ],
    ]);
    $events = new \Voelgoed\PlatformCore\Event\EventParticipationRepository();
    $products = new \Voelgoed\PlatformCore\Product\ProductContributionRepository($events);
    $ids = array_merge($ids, $episodes, $events->events_for_person($id), $products->products_for_person($id));
    foreach ([$vars, $filters] as $scope) {
        if (!empty($scope['post__in'])) $ids = array_intersect($ids, $scope['post__in']);
        $ids = array_diff($ids, $scope['post__not_in'] ?? []);
    }
    $filters['post__in'] = array_values(array_unique($ids)) ?: [0];
    return $filters;
}, 10, 2);

// Bricks filters narrow the list. Offer a separate route to the whole subject or person's work.
add_action('wp_enqueue_scripts', static function () {
    if (!is_page(2599)) return;
    wp_add_inline_script('bricks-scripts', <<<'JS'
(() => {
    const bar = document.querySelector('[data-vg-search-bar]');
    const input = bar?.querySelector('input[type="search"]');
    if (!input) return;
    const hint = document.createElement('div');
    hint.setAttribute('aria-live', 'polite');
    hint.style.gridColumn = '1 / -1';
    bar.after(hint);
    const key = text => text.trim().replace(/\s+/g, ' ').replace(/[‘’]/g, "'").toLocaleLowerCase('af');
    let previous;
    function suggest() {
        const term = key(input.value);
        const links = [];
        if (term) {
            const topic = [...document.querySelectorAll('a[data-vg-search-topic]')].find(a => key(a.textContent) === term);
            if (topic) links.push(['Verken die onderwerp ' + topic.textContent, topic.href]);
            const people = [...document.querySelectorAll('select[data-script-id="vspick"] option')].filter(o => o.value && key(o.text) === term);
            if (people.length === 1) links.push(['Verken alles met ' + people[0].text, '/soek/?vg_persoon=' + encodeURIComponent(people[0].value)]);
        }
        const signature = JSON.stringify(links);
        if (signature === previous) return;
        previous = signature;
        hint.hidden = !links.length;
        hint.replaceChildren(...links.map(([label, href]) => {
            const link = document.createElement('a');
            link.href = href;
            link.textContent = label;
            link.className = 'vg-search__otherlink';
            return link;
        }));
    }
    input.addEventListener('input', suggest);
    document.addEventListener('bricks/ajax/end', suggest);
    window.addEventListener('popstate', () => requestAnimationFrame(suggest));
    suggest();
})();
JS);
}, 20);
