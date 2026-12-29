const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const php = fs.readFileSync(__dirname + '/../vg-local-category-filters.php', 'utf8');
const script = php.split("<<<'JS'\n")[1].split('\nJS);')[0];

class Element extends EventTarget {
    dataset = {};
    style = {};
    append(element) { this.last = element; }
    setAttribute(key, value) { this[key] = value; }
    closest() { return null; }
    replaceChildren(...options) { this.options = options; }
    get selectedOptions() { return this.options.filter(o => o.value === this.value); }
}

function fixture(prefix, selected, flat = false, active = null) {
    const container = new Element();
    const controls = [];
    let refresh;
    function select(value) {
        const source = new Element();
        source.parentElement = container;
        source.value = value;
        source.before = parent => controls.push(parent);
        source.after = field => controls.push(field);
        if (prefix === 'depth') source.dataset.scriptId = 'vstpcs';
        source.options = [
            {text: 'All', value: prefix === 'depth' ? '' : '0'},
            ...['A', 'B', 'C', 'D', 'E'].map((term, i) => ({
                value: term, text: term, disabled: term === 'E',
                className: prefix + '-' + (flat ? 0 : [0, 1, 2, 0, 1][i])
            }))
        ];
        container.querySelector = () => source;
        return source;
    }
    const initial = select(selected);
    const document = new Element();
    const selects = [];
    document.createElement = tag => {
        const element = new Element();
        if (tag === 'select') selects.push(element);
        return element;
    };
    document.querySelector = selector => selector === '[data-vg-active]' ? active : selector.includes(prefix === 'depth' ? 'vstpcs' : 'vg_onderwerp') ? initial : null;
    vm.runInNewContext(script, {
        document, window: new Element(), Event,
        Option: function(text, value) { return {text, value}; },
        MutationObserver: class { constructor(fn) { refresh = fn; } observe() {} }
    });
    return {initial, selects, controls, replace(value) {
        const next = select(value);
        refresh();
        return next;
    }};
}

const values = el => el.options.map(o => o.value);
const pick = (el, value) => {
    el.value = value;
    el.dispatchEvent(new Event('change'));
};
for (const prefix of ['depth', 'level']) {
    const f = fixture(prefix, 'C');
    const [parent, child] = f.selects;
    const empty = prefix === 'depth' ? '' : '0';
    assert.deepEqual(values(parent), [empty, 'A', 'D']);
    assert.deepEqual(values(child), ['', 'B']);
    assert.equal(parent.value, 'A');
    assert.equal(child.value, 'B');
    assert.equal(f.initial.value, 'C');
    pick(child, '');
    assert.equal(f.initial.value, 'A');
    pick(parent, 'D');
    assert.equal(child.value, '');
    assert.deepEqual(values(child), ['', 'E']);
    assert.equal(child.options[1].disabled, true);
    const current = prefix === 'depth' ? f.replace(empty) : f.initial;
    assert.equal(parent.value, current.value);
    pick(parent, 'A');
    pick(child, 'B');
    assert.equal(current.value, 'B');
    pick(parent, empty);
    assert.equal(f.controls[1].style.display, 'none');
    assert.equal(fixture(prefix, 'A', true).selects.length, 0);
}
// The native topic button clears the branch. Its companion broadens by one level.
for (const [value, broader] of [['B', 'A'], ['C', 'B']]) {
    const topic = new Element();
    topic.dataset = {filterId: 'vstpcs', filterValue: value};
    topic.textContent = value;
    let narrow;
    topic.parentElement = {after(item) { narrow = item.last; }};
    const person = new Element();
    person.dataset.filterId = 'vspick';
    person.textContent = '3002';
    const list = {
        querySelector: selector => selector.includes('vstpcs') ? topic : null,
        querySelectorAll: () => [topic, narrow, person]
    };
    const {initial} = fixture('depth', value, false, list);
    assert.equal(topic.textContent, 'A');
    assert.equal(narrow['aria-label'], 'Verwyder filter: ' + value);
    assert.equal(person.textContent, 'Onbeskikbare persoon');
    let changes = 0;
    initial.addEventListener('change', () => changes++);
    narrow.dispatchEvent(new Event('click'));
    assert.equal(initial.value, broader);
    assert.equal(changes, 1);
}

// GET links use the applied filters, even when the form has edits or the URL is paginated.
function links(shop, search) {
    const document = new Element();
    const output = new Map();
    const category = shop ? 'product_cat' : 'vg_onderwerp';
    const form = {
        action: 'https://example.test/catalogue/',
        elements: {
            [category]: {options: [
                {}, {value: 'parent', text: 'Parent', className: 'level-0'},
                {value: 'child', text: '  Child', className: 'level-1'}
            ]},
            vg_persoon: {options: [{value: '42', text: 'Contributor'}]}
        },
        after(list) {
            for (const item of list.children) {
                const a = item.last;
                assert.equal(a['aria-label'], 'Verwyder filter: ' + a.textContent);
                output.set(a.textContent, new URL(a.href).searchParams);
            }
        }
    };
    document.createElement = () => new class extends Element {
        children = [];
        append(child) { this.children.push(child); super.append(child); }
        get childElementCount() { return this.children.length; }
    };
    document.querySelector = selector => {
        if (shop && selector === 'form[data-vg-winkel]') return form;
        if (!shop && selector.includes('course_search')) return {form};
        return null;
    };
    vm.runInNewContext(script, {document, URL, URLSearchParams, location: {origin: 'https://example.test', search}});
    return output;
}
const shop = links(true, '?s=A%26B&product_cat=child&min_price=0&max_price=499.99&orderby=price&paged=3&add-to-cart=8');
assert.deepEqual([...shop.keys()], ['A&B', 'Parent', 'Child', 'Vanaf R0', 'Tot R499.99']);
assert.deepEqual(Object.fromEntries(shop.get('Child')), {
    vg_winkel: '1', post_type: 'product', product_cat: 'parent', s: 'A&B',
    min_price: '0', max_price: '499.99', orderby: 'price'
});
assert(!shop.get('Parent').has('product_cat'));
assert(!shop.get('Vanaf R0').has('min_price'));
assert(!shop.get('Tot R499.99').has('max_price'));
assert(!shop.get('A&B').has('s'));
const courses = links(false, '?vg_onderwerp=child&vg_persoon=42&vg_volgorde=date-ASC');
assert.deepEqual(Object.fromEntries(courses.get('Contributor')), {vg_onderwerp: 'child', vg_volgorde: 'date-ASC'});
assert.equal(courses.get('Child').get('vg_onderwerp'), 'parent');
assert.deepEqual([...links(false, '?vg_persoon=999').keys()], ['Onbeskikbare persoon']);
assert.equal(links(false, '?vg_onderwerp=0&vg_volgorde=date-ASC').size, 0);
assert.equal(links(true, '?orderby=price').size, 0);
console.log('Two-level category filters and catalogue links passed');
