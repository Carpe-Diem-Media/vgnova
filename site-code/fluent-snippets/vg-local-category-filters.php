<?php
if (home_url() !== 'http://localhost:10039') return;

add_action('wp_enqueue_scripts', static function () {
    if (!is_page(2599) && !is_post_type_archive(['mto-course', 'tc_events'])
        && !(function_exists('is_shop') && is_shop())) return;

    wp_add_inline_style('bricks-frontend', <<<'CSS'
.vg-catalogue__active {display:flex;flex-wrap:wrap;gap:var(--space-xs);margin-block:var(--space-s);padding:0;list-style:none}
.vg-catalogue__active:empty {display:none}
.vg-catalogue__active li {max-width:100%;min-width:0}
.vg-catalogue__active :is(a,button.bricks-button) {display:inline-flex;align-items:center;gap:var(--space-xs);min-height:44px;max-width:100%;white-space:normal;text-align:start;overflow-wrap:anywhere;padding:var(--space-xs) var(--space-s);color:var(--base-ultra-dark);background:var(--base-ultra-light);border:var(--border-width) solid currentColor;border-radius:var(--radius-m)}
.vg-catalogue__active :is(a,button)::after {content:'×';flex:none;font-size:1.25em}
.vg-catalogue__active :is(a,button):hover {text-decoration:underline}
.vg-catalogue__active :is(a,button):focus-visible {outline:var(--focus-width) solid currentColor;outline-offset:var(--focus-offset)}
CSS);
    // Keep one native value for Bricks AJAX, history and the catalogue GET forms.
    wp_add_inline_script('bricks-scripts', <<<'JS'
(() => {
    // Both native walkers emit parents before descendants. Preserve their order and counts.
    function levels(options, selected) {
        const roots = [], children = [];
        let root = '', child = '', current = null;
        for (const option of options) {
            const match = option.className.match(/(?:^|\s)(?:depth|level)-(\d+)\b/);
            if (!match) return null;
            const depth = Number(match[1]);
            if (depth === 0) {
                root = option.value;
                child = '';
                roots.push(option);
            } else if (depth === 1) {
                child = option.value;
                children.push({root, option});
            }
            if (option.value === selected) current = {root, child, depth};
        }
        return {roots, children, current};
    }

    // Use the applied URL, not unsaved form edits. Start at the form action to drop pagination.
    function catalogue(form, shop) {
        if (!form) return;
        const category = shop ? 'product_cat' : 'vg_onderwerp';
        const phrase = shop ? 's' : 'course_search';
        const fields = shop ? ['min_price', 'max_price', 'orderby'] : ['vg_persoon', 'vg_volgorde'];
        const applied = new URLSearchParams(location.search);
        const base = new URL(form.action);
        if (base.origin !== location.origin) return;
        if (shop) {
            base.searchParams.set('vg_winkel', '1');
            base.searchParams.set('post_type', 'product');
        }
        for (const key of [category, phrase, ...fields]) {
            const value = applied.get(key);
            if (value && !(key === 'vg_onderwerp' && value === '0')) base.searchParams.set(key, value);
        }
        const list = document.createElement('ul');
        list.className = 'vg-catalogue__active';
        list.setAttribute('aria-label', 'Aktiewe filters');
        function link(label, key, wider) {
            const url = new URL(base);
            if (wider) url.searchParams.set(key, wider);
            else url.searchParams.delete(key);
            const item = document.createElement('li');
            const anchor = document.createElement('a');
            anchor.href = url.href;
            anchor.textContent = label;
            anchor.setAttribute('aria-label', 'Verwyder filter: ' + label);
            item.append(anchor);
            list.append(item);
        }
        const get = key => base.searchParams.get(key);
        if (get(phrase)) link(get(phrase), phrase);
        if (get(category)) {
            const options = Array.from(form.elements[category]?.options || []).slice(1);
            const current = levels(options, get(category))?.current;
            const name = value => optionLabel(options.find(o => o.value === value));
            if (current) {
                link(name(current.root), category);
                if (current.child) link(name(get(category)), category, current.depth > 1 ? current.child : current.root);
            } else {
                link(shop ? 'Onbeskikbare kategorie' : 'Onbeskikbare onderwerp', category);
            }
        }
        if (shop) {
            if (get('min_price')) link('Vanaf R' + get('min_price'), 'min_price');
            if (get('max_price')) link('Tot R' + get('max_price'), 'max_price');
        } else if (get('vg_persoon')) {
            const people = Array.from(form.elements.vg_persoon?.options || []);
            link(people.find(o => o.value === get('vg_persoon'))?.text || 'Onbeskikbare persoon', 'vg_persoon');
        }
        if (list.childElementCount) form.after(list);
    }

    catalogue(document.querySelector('form[data-vg-winkel]'), true);
    catalogue(document.querySelector('form[role="search"] input[name="course_search"]')?.form, false);

    function optionLabel(option) {
        return option.text.replace(/^[\s\u2068—]+/, '').replace(/\u2069/g, '');
    }

    function enhance(source, label, sublabel, all) {
        if (!source) return;
        const [first, ...items] = source.options;
        const tree = levels(items, source.value);
        if (!first || !tree?.children.length) {
            if (source.dataset.scriptId) bindActive(source.dataset.scriptId);
            return;
        }

        const parent = document.createElement('select');
        parent.dataset.vgParent = source.name;
        parent.setAttribute('aria-label', label);
        const child = document.createElement('select');
        child.dataset.vgChild = source.name;
        const field = document.createElement('label');
        field.append(sublabel, child);
        const note = document.createElement('small');
        const wrapper = source.closest('label');
        if (source.dataset.scriptId === 'vstpcs') {
            parent.className = child.className = 'vg-search__select';
            field.className = 'vg-search__field';
        }
        source.before(parent);
        (wrapper || source).after(field);
        field.append(note);
        source.style.display = 'none';

        function copy(option) {
            const item = new Option(optionLabel(option), option.value);
            item.disabled = option.disabled;
            return item;
        }
        function sync() {
            const [placeholder, ...options] = source.options;
            const state = levels(options, source.value);
            if (!placeholder || !state) return;
            const current = state.current;
            parent.replaceChildren(copy(placeholder), ...state.roots.map(copy));
            parent.value = current?.root ?? placeholder.value;
            const choices = state.children.filter(entry => entry.root === parent.value);
            child.replaceChildren(new Option(all, ''), ...choices.map(entry => copy(entry.option)));
            child.value = current?.child || '';
            field.style.display = choices.length ? 'grid' : 'none';
            // Preserve a shared URL for a deeper term until the reader changes the filter.
            note.textContent = current?.depth > 1 ? 'Aktiewe filter: ' + copy(source.selectedOptions[0]).text : '';
            note.hidden = !note.textContent;
        }
        function choose(value) {
            source.value = value;
            sync();
            source.dispatchEvent(new Event('change', {bubbles: true}));
        }
        parent.addEventListener('change', () => choose(parent.value));
        child.addEventListener('change', () => choose(child.value || parent.value));
        // Bricks replaces the select node when it refreshes the counts.
        if (source.dataset.scriptId) {
            const container = source.parentElement;
            const selector = 'select[data-script-id="' + source.dataset.scriptId + '"]';
            new MutationObserver(() => {
                const replacement = container.querySelector(selector);
                if (!replacement || replacement === source) return;
                source = replacement;
                source.style.display = 'none';
                sync();
            }).observe(container, {childList: true});
            document.addEventListener('bricks/ajax/end', () => requestAnimationFrame(sync));
        }
        source.parentElement.addEventListener('change', event => {
            if (event.target === source) sync();
        });
        window.addEventListener('pageshow', sync);
        window.addEventListener('popstate', () => requestAnimationFrame(sync));
        sync();

        if (source.dataset.scriptId) bindActive(source.dataset.scriptId, parent, child, choose, () => source.value);
    }

    function bindActive(id, parent, child, choose, current) {
        // Bricks stores one topic value. Its own clear button removes the whole branch.
        if (!document.querySelector('[data-vg-active]')) return;
        let pendingFocus = null;
        function activeFilters() {
            const list = document.querySelector('[data-vg-active]');
            if (!list) return;
            const topic = list.querySelector('[data-filter-id="' + id + '"]');
            if (topic && child?.value && topic.dataset.filterValue === current()
                && !list.querySelector('[data-vg-narrow]')) {
                const item = document.createElement('li');
                const narrow = document.createElement('button');
                narrow.type = 'button';
                narrow.className = 'bricks-button';
                narrow.dataset.vgNarrow = '1';
                narrow.textContent = topic.textContent;
                const wider = current() === child.value ? parent.value : child.value;
                narrow.addEventListener('click', () => choose(wider));
                item.append(narrow);
                topic.parentElement.after(item);
                topic.textContent = parent.selectedOptions[0].text.replace(/\s*\(\d+\)$/, '');
            }
            for (const button of list.querySelectorAll('button')) {
                if (button.dataset.filterId === 'evarea') {
                    const town = document.querySelector('select[data-script-id="evarea"]');
                    if (town?.value && town.value === button.dataset.filterValue) {
                        button.textContent = optionLabel(town.selectedOptions[0]).replace(/\s*\(\d+\)$/, '');
                    }
                }
                if (button.dataset.filterId === 'vspick' && /^\d+$/.test(button.textContent)) {
                    button.textContent = 'Onbeskikbare persoon';
                }
                button.setAttribute('aria-label', 'Verwyder filter: ' + button.textContent);
            }
            if (pendingFocus && !pendingFocus.isConnected) {
                if (document.activeElement === document.body) {
                    (list.querySelector('button') || document.querySelector('[data-vg-search-bar] input') || parent || document.querySelector('[data-script-id="evkind"]'))?.focus();
                }
                pendingFocus = null;
            }
        }
        document.addEventListener('click', event => {
            pendingFocus = event.target.closest('[data-vg-active] button');
        }, true);
        document.addEventListener('bricks/ajax/end', () => requestAnimationFrame(activeFilters));
        activeFilters();
    }

    enhance(document.querySelector('select[data-script-id="vstpcs"]'), 'Onderwerp', 'Subonderwerp', 'Alle subonderwerpe');
    enhance(document.querySelector('select[name="vg_onderwerp"]'), 'Onderwerp', 'Subonderwerp', 'Alle subonderwerpe');
    enhance(document.querySelector('[data-vg-winkel] select[name="product_cat"]'), 'Kategorie', 'Subkategorie', 'Alle subkategorieë');
    enhance(document.querySelector('select[data-script-id="evkind"]'), 'Soort geleentheid', 'Subsoort', 'Alle subsoorte');
})();
JS);
}, 100);
