// VG Nova Architecture Explorer. Renders window.VGN_DATA (data/bundle.js) offline.
// Data lives in the generated bundle; this file only renders it.
(function () {
  'use strict';

  const D = window.VGN_DATA;
  const G = window.VGNGraph;
  const REPO = 'https://github.com/Carpe-Diem-Media/vgnova';

  // ------------------------------------------------------------------ DOM helpers
  function h(tag, attrs, ...kids) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') el.className = v;
      else if (k === 'text') el.textContent = v;
      else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (k === 'html') throw new Error('html attribute is not allowed');
      else el.setAttribute(k, v === true ? '' : v);
    }
    for (const kid of kids.flat(Infinity)) {
      if (kid === null || kid === undefined || kid === false) continue;
      el.append(kid instanceof Node ? kid : document.createTextNode(String(kid)));
    }
    return el;
  }
  const svgNS = 'http://www.w3.org/2000/svg';
  function icon(name) {
    const s = document.createElementNS(svgNS, 'svg');
    s.setAttribute('viewBox', '0 0 16 16'); s.setAttribute('aria-hidden', 'true'); s.setAttribute('fill', 'none');
    s.setAttribute('stroke', 'currentColor'); s.setAttribute('stroke-width', '1.6'); s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round');
    const paths = ICONS[name] || ICONS.unknown;
    for (const [t, a] of paths) { const e = document.createElementNS(svgNS, t); for (const [k, v] of Object.entries(a)) e.setAttribute(k, v); s.append(e); }
    return s;
  }
  const ICONS = {
    verified: [['circle', { cx: 8, cy: 8, r: 6.5 }], ['path', { d: 'M5 8.2l2 2 4-4.4' }]],
    implemented: [['circle', { cx: 8, cy: 8, r: 6.5 }], ['circle', { cx: 8, cy: 8, r: 2.2, fill: 'currentColor' }]],
    partial: [['circle', { cx: 8, cy: 8, r: 6.5 }], ['path', { d: 'M8 1.5a6.5 6.5 0 0 1 0 13z', fill: 'currentColor' }]],
    missing: [['circle', { cx: 8, cy: 8, r: 6.5 }], ['path', { d: 'M5.5 5.5l5 5M10.5 5.5l-5 5' }]],
    decision: [['path', { d: 'M8 1.5l6.5 6.5L8 14.5 1.5 8z' }], ['path', { d: 'M8 5.2v3.3M8 10.8v.1' }]],
    unknown: [['circle', { cx: 8, cy: 8, r: 6.5, 'stroke-dasharray': '2 2' }], ['path', { d: 'M6.4 6.3a1.7 1.7 0 1 1 2.3 1.6c-.5.2-.7.6-.7 1.1M8 11v.1' }]],
    fit: [['path', { d: 'M2 6V2h4M10 2h4v4M14 10v4h-4M6 14H2v-4' }]],
    plus: [['path', { d: 'M8 3v10M3 8h10' }]],
    minus: [['path', { d: 'M3 8h10' }]],
    download: [['path', { d: 'M8 2v8M4.5 7L8 10.5 11.5 7M3 13.5h10' }]],
    close: [['path', { d: 'M4 4l8 8M12 4l-8 8' }]],
    menu: [['path', { d: 'M2.5 4h11M2.5 8h11M2.5 12h11' }]],
    sun: [['circle', { cx: 8, cy: 8, r: 3 }], ['path', { d: 'M8 1v1.5M8 13.5V15M1 8h1.5M13.5 8H15M3 3l1 1M12 12l1 1M3 13l1-1M12 4l1-1' }]],
    print: [['path', { d: 'M4 6V2h8v4M4 12H2.5V6.5h11V12H12M4 10h8v4H4z' }]],
    layout: [['path', { d: 'M2 3h4v4H2zM10 9h4v4h-4zM6 5h2v6h2' }]],
    deps: [['circle', { cx: 3.5, cy: 8, r: 1.8 }], ['circle', { cx: 12.5, cy: 4, r: 1.8 }], ['circle', { cx: 12.5, cy: 12, r: 1.8 }], ['path', { d: 'M5.2 7.3l5.6-2.5M5.2 8.7l5.6 2.5' }]],
  };

  // ------------------------------------------------------------------ vocab
  const VISUAL = {
    verified: 'Verified', implemented: 'Implemented, not verified', partial: 'Partial',
    missing: 'Missing', decision: 'Decision needed', unknown: 'Unknown',
  };
  const DIMS = [
    ['source_confirmed', 'Source confirmed'], ['source_merged', 'Source merged'], ['runtime_applied', 'Runtime applied'],
    ['behavior_verified', 'Behaviour verified'], ['business_approved', 'Business approved'], ['migration_ready', 'Migration ready'], ['launch_ready', 'Launch ready'],
  ];
  const EVID = ['YES', 'PARTIAL', 'NO', 'UNKNOWN', 'NOT_APPLICABLE'];
  const EVID_LABEL = { YES: 'Yes', PARTIAL: 'Partial', NO: 'No', UNKNOWN: 'Unknown', NOT_APPLICABLE: 'Not applicable' };
  const DOMAINS = ['presentation', 'content', 'identity', 'commerce', 'memberships', 'learning', 'events', 'media', 'crm', 'operations', 'platform'];
  const DOMAIN_LABEL = { presentation: 'Presentation', content: 'Content', identity: 'Identity and Mense', commerce: 'Commerce', memberships: 'Memberships', learning: 'Learning', events: 'Events', media: 'Media', crm: 'CRM', operations: 'Operations', platform: 'Platform' };
  const LAYERS = ['actor', 'presentation', 'platform', 'domain_plugin', 'adapter', 'data_model', 'storage', 'external', 'operations'];
  const LAYER_LABEL = { actor: 'Actors', presentation: 'Presentation', platform: 'Platform', domain_plugin: 'Domain plugins', adapter: 'Adapters and custom code', data_model: 'Data model', storage: 'Storage', external: 'External services', operations: 'Operations' };
  const ACTIONS = ['KEEP', 'CREATE', 'CONFIGURE', 'CORRECT', 'INTEGRATE', 'VERIFY', 'DECIDE', 'RECONCILE', 'DEFER', 'LEGACY'];
  const ACTION_HINT = {
    KEEP: 'Works as intended; leave it', CREATE: 'New build; needs proof native tools fall short', CONFIGURE: 'Settings or content in existing tools',
    CORRECT: 'Fix a defect or a wrong record', INTEGRATE: 'Connect existing parts', VERIFY: 'Prove behaviour that may already work',
    DECIDE: 'Owner decision outstanding', RECONCILE: 'Sources disagree; settle the record', DEFER: 'Parked until a named gate', LEGACY: 'Retire after consumers move',
  };
  const BUILD_ACTIONS = new Set(['CREATE', 'CONFIGURE', 'CORRECT', 'INTEGRATE']);
  const SEVERITY_ORDER = { blocker: 0, high: 1, medium: 2, low: 3, undefined: 4 };
  const LEGACY_STAGES = ['discover', 'design', 'implement', 'migrate_data', 'migrate_consumers', 'verify', 'decommission', 'verify_removal'];
  const TYPE_LABEL = { actor: 'Actor', wp_core: 'WordPress core', plugin: 'Plugin', custom_plugin: 'Custom plugin', mu_plugin: 'MU plugin', snippet: 'Snippet', theme: 'Theme', code_module: 'Code module', external: 'External service', cpt: 'Post type', taxonomy: 'Taxonomy', acf_group: 'ACF field group', options_page: 'ACF options page', bricks_template: 'Bricks template', entity: 'Entity', identity: 'Identity', storage: 'Storage', operation: 'Operation' };

  const comp = new Map(D.components.map((c) => [c.id, c]));
  const relById = new Map(D.relationships.map((r) => [r.id, r]));
  const reqById = new Map(D.requirements.map((r) => [r.id, r]));
  const gapById = new Map(D.gaps.map((g) => [g.id, g]));
  const legById = new Map(D.legacy.map((l) => [l.id, l]));
  const lcById = new Map(D.lifecycles.map((l) => [l.id, l]));
  const jById = new Map(D.journeys.map((j) => [j.id, j]));
  const pkgById = new Map(D.roadmap.map((p) => [p.id, p]));
  const planeById = new Map((D.plane?.items || []).map((p) => [p.id, p]));

  const relsOf = new Map();
  for (const r of D.relationships) for (const id of [r.source, r.target]) { if (!relsOf.has(id)) relsOf.set(id, []); relsOf.get(id).push(r); }
  const gapsOf = new Map();
  for (const g of D.gaps) for (const id of g.components || []) { if (!gapsOf.has(id)) gapsOf.set(id, []); gapsOf.get(id).push(g); }
  const reqsOf = new Map();
  for (const r of D.requirements) for (const id of r.supports || []) { if (!reqsOf.has(id)) reqsOf.set(id, []); reqsOf.get(id).push(r); }
  const legOf = new Map();
  for (const l of D.legacy) for (const id of [...(l.legacy_components || []), ...(l.replacement_components || [])]) { if (!legOf.has(id)) legOf.set(id, []); legOf.get(id).push(l); }

  const countBy = (xs, f) => xs.reduce((m, x) => { const k = f(x); m[k] = (m[k] || 0) + 1; return m; }, {});
  const uniq = (xs) => [...new Set(xs)];

  // ------------------------------------------------------------------ small renderers
  function status(v, marker) {
    const val = VISUAL[v] ? v : 'unknown';
    return h('span', { class: 'st', 'data-v': val }, icon(val), VISUAL[val], marker ? h('span', { class: 'marker', text: marker }) : null);
  }
  function dims(st) {
    if (!st) return null;
    return h('div', { class: 'dims' }, DIMS.map(([k, label]) => {
      const v = st[k] || 'UNKNOWN';
      return h('div', { class: 'dim', 'data-e': v }, h('span', { text: label }), h('b', { text: EVID_LABEL[v] || v }));
    }));
  }
  function ref(kind, id, label) {
    return h('button', { class: 'ref', type: 'button', onclick: () => inspect(kind, id), title: `Inspect ${id}` }, label || id);
  }
  function planeLink(id) {
    const p = planeById.get(id);
    // Only follow https links from the snapshot; otherwise build the browse URL for the same workspace.
    const url = /^https:\/\//.test(p?.url || '') ? p.url : `https://app.plane.so/symphony-development/browse/${id}/`;
    return h('a', { href: url, target: '_blank', rel: 'noopener', title: p ? `${p.name} (${p.state}, observed ${D.plane.observed_at})` : 'Not in the Plane snapshot' }, id, p ? ` ${p.state}` : '');
  }
  function docLinks(doc) {
    // Match GitHub PR references before stripping anchors, since the PR number follows a '#'.
    if (doc.startsWith('github:')) {
      const m = doc.match(/PR#(\d+)/);
      const url = m ? `${REPO}/pull/${m[1]}` : REPO;
      return [h('a', { href: url, target: '_blank', rel: 'noopener' }, doc.slice(7).trim())];
    }
    const clean = doc.split('#')[0].trim();
    if (clean.startsWith('plane:')) return [planeLink(clean.slice(6))];
    const base = D.meta.baseline_commit && D.meta.baseline_commit !== 'UNKNOWN' ? D.meta.baseline_commit : 'main';
    return [
      h('a', { href: `../../../${clean}`, title: 'Open in this checkout' }, clean),
      ' ',
      h('a', { href: `${REPO}/blob/${base}/${clean}`, target: '_blank', rel: 'noopener', title: 'Open on GitHub at the baseline commit' }, '(GitHub)'),
    ];
  }
  function evidence(list) {
    if (!list || !list.length) return h('p', { class: 'view-note', text: 'No evidence recorded.' });
    return h('div', null, list.map((e) => h('div', { class: 'ev' },
      docLinks(e.doc),
      e.loc ? h('div', { class: 'loc', text: e.loc }) : null,
      e.date ? h('div', { class: 'date', text: `Observed ${e.date}` }) : null,
      e.note ? h('div', { text: e.note }) : null)));
  }
  function planeList(ids) {
    if (!ids || !ids.length) return null;
    return h('ul', { class: 'chiplist' }, ids.map((id) => h('li', null, planeLink(id))));
  }
  function table(cols, rows, opts = {}) {
    // cols: [{ key, label, render(row), sort(row), num }]
    let sortKey = opts.sortKey || null; let dir = 1;
    const wrap = h('div', { class: 'table-wrap' });
    const draw = () => {
      let data = rows.slice();
      if (sortKey) {
        const c = cols.find((x) => x.key === sortKey);
        const val = c.sort || ((r) => r[c.key]);
        data.sort((a, b) => { const x = val(a); const y = val(b); return (x > y ? 1 : x < y ? -1 : 0) * dir; });
      }
      const thead = h('thead', null, h('tr', null, cols.map((c) => h('th', { scope: 'col', class: c.num ? 'num' : null, 'aria-sort': sortKey === c.key ? (dir > 0 ? 'ascending' : 'descending') : null },
        c.nosort ? c.label : h('button', { class: 'sort', type: 'button', onclick: () => { dir = sortKey === c.key ? -dir : 1; sortKey = c.key; draw(); } }, c.label)))));
      const tbody = h('tbody');
      for (const r of data) {
        const tr = h('tr', { tabindex: '0', class: opts.rowClass ? opts.rowClass(r) : null, 'aria-selected': opts.selected && opts.selected(r) ? 'true' : null });
        if (opts.onRow) {
          tr.addEventListener('click', (e) => { if (e.target.closest('a, button')) return; opts.onRow(r, tr); });
          tr.addEventListener('keydown', (e) => { if (e.key === 'Enter') opts.onRow(r, tr); });
        }
        for (const c of cols) tr.append(h('td', { class: c.num ? 'num' : null }, c.render ? c.render(r) : (r[c.key] ?? '')));
        tbody.append(tr);
      }
      wrap.replaceChildren(h('table', null, opts.caption ? h('caption', { class: 'visually-hidden', text: opts.caption }) : null, thead, tbody));
    };
    draw();
    if (!rows.length) return emptyState(opts.empty || 'Nothing matches these filters.', opts.onClear);
    return wrap;
  }
  function emptyState(msg, onClear) {
    return h('div', { class: 'state' }, h('h2', { text: 'No matching items' }), h('p', { text: msg }),
      onClear ? h('p', null, h('button', { class: 'btn', type: 'button', onclick: onClear }, 'Clear filters')) : null);
  }
  function legend(extra) {
    return h('div', { class: 'legend', 'aria-label': 'Status legend' },
      Object.keys(VISUAL).map((v) => status(v)),
      h('span', null, h('span', { class: 'dash', 'aria-hidden': 'true' }), 'Dashed outline: legacy, proposed or deferred'),
      extra || null);
  }
  function head(n, title, intro, note) {
    return h('div', { class: 'view-head' }, h('h1', { text: title }), intro ? h('p', { text: intro }) : null, note ? h('p', { class: 'view-note', text: note }) : null);
  }

  // ------------------------------------------------------------------ state and routing
  const state = { view: 'overview', f: {}, sel: null, params: {} };
  const FILTER_KEYS = ['domain', 'visual', 'dimension', 'dimValue', 'origin', 'canon', 'internal', 'keepIsolated'];

  function readHash() {
    const raw = location.hash.replace(/^#\/?/, '');
    const [view, query] = raw.split('?');
    const p = new URLSearchParams(query || '');
    state.view = VIEWS.find((v) => v.id === view) ? view : 'overview';
    state.f = {};
    for (const k of FILTER_KEYS) if (p.has(k)) state.f[k] = ['internal', 'keepIsolated'].includes(k) ? p.get(k) === '1' : p.get(k);
    state.params = Object.fromEntries([...p.entries()].filter(([k]) => !FILTER_KEYS.includes(k) && k !== 'sel'));
    state.sel = p.get('sel');
  }
  function writeHash(replace) {
    const p = new URLSearchParams();
    for (const [k, v] of Object.entries(state.f)) if (v !== undefined && v !== '' && v !== false) p.set(k, v === true ? '1' : v);
    for (const [k, v] of Object.entries(state.params)) if (v !== undefined && v !== '') p.set(k, v);
    if (state.sel) p.set('sel', state.sel);
    const q = p.toString();
    const next = `#${state.view}${q ? '?' + q : ''}`;
    if (location.hash !== next) (replace ? history.replaceState(null, '', next) : history.pushState(null, '', next));
  }
  function go(view, params = {}, keepFilters = false) {
    state.view = view; state.params = params;
    if (!keepFilters) state.f = {};
    writeHash(); render();
  }
  function setFilter(k, v) { if (v === '' || v === false) delete state.f[k]; else state.f[k] = v; writeHash(true); render(); }
  function setParam(k, v) { if (v === '' || v === null || v === false) delete state.params[k]; else state.params[k] = v; writeHash(true); render(); }

  // ------------------------------------------------------------------ filter bar
  function filterBar(opts = {}) {
    const f = state.f;
    const sel = (key, label, options) => h('label', null, label, h('select', { 'data-filter': key, onchange: (e) => setFilter(key, e.target.value) },
      h('option', { value: '', text: 'All' }), options.map(([v, l]) => h('option', { value: v, selected: f[key] === v ? true : null, text: l }))));
    const bar = h('div', { class: 'filters', role: 'group', 'aria-label': 'Filters' },
      sel('domain', 'Domain', DOMAINS.map((d) => [d, DOMAIN_LABEL[d]])),
      sel('visual', 'Status', Object.entries(VISUAL)),
      sel('dimension', 'Evidence dimension', DIMS),
      f.dimension ? sel('dimValue', 'Evidence value', EVID.map((e) => [e, EVID_LABEL[e]])) : null,
      opts.noOrigin ? null : sel('origin', 'Native or custom', [['native', 'Native and third-party'], ['custom', 'Custom code']]),
      sel('canon', 'Canonical or legacy', [['canonical', 'Canonical'], ['legacy', 'Legacy'], ['transitional', 'Transitional'], ['proposed', 'Proposed']]),
      opts.internal ? h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: f.internal ? true : null, onchange: (e) => setFilter('internal', e.target.checked) }), 'Show internal types') : null,
      opts.isolated ? h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: f.keepIsolated ? true : null, onchange: (e) => setFilter('keepIsolated', e.target.checked) }), 'Keep unconnected nodes') : null,
      opts.extra || null,
      Object.keys(f).length ? h('button', { class: 'btn quiet', type: 'button', onclick: () => { state.f = {}; writeHash(true); render(); } }, 'Clear') : null,
      opts.count !== undefined ? h('span', { class: 'count', text: opts.count }) : null);
    return bar;
  }
  const filteredComponents = (pred, internalDefault) => D.components.filter((c) => pred(c) && G.passes(c, { ...state.f, internal: internalDefault || state.f.internal }));

  // ------------------------------------------------------------------ colours for the canvas
  function resolveColor(cssVar) {
    const probe = document.createElement('span');
    probe.style.color = `var(${cssVar})`; probe.style.display = 'none';
    document.body.append(probe);
    const cs = getComputedStyle(probe).color; probe.remove();
    const cv = document.createElement('canvas'); cv.width = cv.height = 1;
    const ctx = cv.getContext('2d'); ctx.fillStyle = cs; ctx.fillRect(0, 0, 1, 1);
    const [r, g, b] = ctx.getImageData(0, 0, 1, 1).data;
    return `#${[r, g, b].map((x) => x.toString(16).padStart(2, '0')).join('')}`;
  }
  function palette() {
    const p = {};
    for (const v of Object.keys(VISUAL)) { p[v] = resolveColor(`--st-${v}`); p[`${v}-wash`] = resolveColor(`--st-${v}-wash`); }
    for (const k of ['paper', 'paper-2', 'ink', 'ink-2', 'muted', 'rule', 'rule-2', 'accent', 'accent-wash']) p[k] = resolveColor(`--color-${k}`);
    return p;
  }

  // ------------------------------------------------------------------ Cytoscape graphs
  const SHAPE = { actor: 'ellipse', plugin: 'round-rectangle', custom_plugin: 'cut-rectangle', mu_plugin: 'cut-rectangle', snippet: 'tag', theme: 'round-rectangle', code_module: 'cut-rectangle', external: 'round-hexagon', cpt: 'rectangle', taxonomy: 'round-tag', acf_group: 'round-rectangle', options_page: 'round-rectangle', bricks_template: 'round-rectangle', entity: 'rectangle', identity: 'ellipse', storage: 'barrel', wp_core: 'round-rectangle', operation: 'round-octagon', package: 'round-rectangle', state: 'round-rectangle' };
  const short = (s, n = 30) => (s && s.length > n ? s.slice(0, n - 1) + '…' : s || '');
  let cy = null;

  function cyStyle(P) {
    return [
      { selector: 'node', style: {
        shape: 'data(shape)', 'background-color': 'data(wash)', 'border-color': 'data(color)', 'border-width': 2, 'border-style': 'data(border)',
        label: 'data(label)', 'font-size': 11, 'font-family': 'system-ui, sans-serif', color: P.ink, 'text-wrap': 'wrap', 'text-max-width': 150,
        'text-valign': 'center', 'text-halign': 'center', width: labelW, height: labelH, padding: 10 } },
      { selector: 'node[kind = "domain"]', style: { 'font-size': 14, 'font-weight': 600, padding: 16 } },
      { selector: 'edge', style: {
        width: 1.4, 'line-color': 'data(color)', 'target-arrow-color': 'data(color)', 'source-arrow-color': 'data(color)', 'target-arrow-shape': 'triangle',
        'source-arrow-shape': 'data(srcArrow)', 'arrow-scale': 0.8, 'curve-style': 'bezier', 'line-style': 'data(line)', opacity: 0.85,
        label: 'data(label)', 'font-size': 9, color: P['ink-2'], 'text-background-color': P.paper, 'text-background-opacity': 0.9, 'text-background-padding': 2, 'text-rotation': 'autorotate' } },
      { selector: 'edge[w]', style: { width: 'data(w)' } },
      { selector: '.faded', style: { opacity: 0.12 } },
      { selector: 'node.hl', style: { 'border-width': 4 } },
      { selector: 'node.upstream', style: { 'border-width': 4, 'overlay-color': P.decision, 'overlay-opacity': 0.12 } },
      { selector: 'node.downstream', style: { 'border-width': 4, 'overlay-color': P.accent, 'overlay-opacity': 0.12 } },
      { selector: 'node:selected', style: { 'border-width': 5, 'overlay-color': P.accent, 'overlay-opacity': 0.15 } },
      { selector: 'edge:selected', style: { width: 3.5, opacity: 1 } },
      { selector: 'edge.hl', style: { width: 2.6, opacity: 1 } },
    ];
  }
  // Size nodes from their label text; Cytoscape deprecated width: 'label'.
  const lines = (n) => String(n.data('label') || '').split('\n');
  const labelW = (n) => Math.min(150, Math.max(...lines(n).map((l) => l.length)) * (n.data('kind') === 'domain' ? 8 : 6.4) + 4);
  const labelH = (n) => Math.min(6, Math.ceil(lines(n).reduce((k, l) => k + Math.max(1, Math.ceil(l.length * 6.4 / 150)), 0))) * 14;
  const dashed = (st, canonical) => (st?.marker || canonical === 'legacy' ? 'dashed' : 'solid');

  function nodeEl(c, P) {
    const v = c.status?.visual || 'unknown';
    return { group: 'nodes', data: { id: c.id, kind: 'component', label: short(c.name || c.id, 34) + '\n' + (TYPE_LABEL[c.type] || c.type), shape: SHAPE[c.type] || 'round-rectangle', color: P[v], wash: P[`${v}-wash`], border: dashed(c.status, c.canonical), status: v, type: c.type } };
  }
  function edgeEl(r, P, showLabel) {
    const v = r.status?.visual || 'unknown';
    const weak = ['logical', 'unknown'].includes(r.mechanism) || r.status?.marker;
    return { group: 'edges', data: { id: r.id, source: r.source, target: r.target, kind: 'relationship', color: P[v], line: weak ? 'dashed' : 'solid', srcArrow: r.direction === 'bidirectional' ? 'triangle' : 'none', label: showLabel ? `${r.type.replace(/_/g, ' ')} (${r.mechanism.replace(/_/g, ' ')}${r.cardinality && r.cardinality !== 'UNKNOWN' ? ', ' + r.cardinality : ''})` : '' } };
  }

  function graphPanel(elements, opts = {}) {
    const P = palette();
    const box = h('div', { class: `graph${opts.short ? ' short' : ''}`, role: 'img', 'aria-label': opts.label || 'Architecture graph. Use the tables below for a text view.' });
    const statusLine = h('div', { class: 'graph-status', 'aria-live': 'polite' });
    // Dense component graphs start in a force layout; ranked layouts remain one click away.
    const MODES = opts.layout ? [opts.layout] : ['cose', 'LR', 'TB'];
    const MODE_LABEL = { cose: 'Force layout', LR: 'Left to right', TB: 'Top to bottom', circle: 'Circle', dagre: 'Ranked' };
    let mode = 0;
    let depMode = false;
    const tools = h('div', { class: 'graph-tools no-print' },
      h('button', { class: 'btn', type: 'button', title: 'Fit to screen', onclick: () => cy && cy.fit(undefined, 30) }, icon('fit'), h('span', { class: 'visually-hidden', text: 'Fit' })),
      h('button', { class: 'btn', type: 'button', title: 'Zoom in', onclick: () => cy && cy.zoom({ level: cy.zoom() * 1.25, renderedPosition: { x: box.clientWidth / 2, y: box.clientHeight / 2 } }) }, icon('plus'), h('span', { class: 'visually-hidden', text: 'Zoom in' })),
      h('button', { class: 'btn', type: 'button', title: 'Zoom out', onclick: () => cy && cy.zoom({ level: cy.zoom() / 1.25, renderedPosition: { x: box.clientWidth / 2, y: box.clientHeight / 2 } }) }, icon('minus'), h('span', { class: 'visually-hidden', text: 'Zoom out' })),
      MODES.length > 1 ? h('button', { class: 'btn', type: 'button', title: 'Switch between force, left-to-right and top-to-bottom layouts', onclick: (e) => { mode = (mode + 1) % MODES.length; e.currentTarget.lastChild.textContent = MODE_LABEL[MODES[mode]]; layout(); } }, icon('layout'), MODE_LABEL[MODES[0]]) : null,
      opts.noDeps ? null : h('button', { class: 'btn', type: 'button', 'aria-pressed': 'false', title: 'Click a node to see what it depends on and what depends on it', onclick: (e) => { depMode = !depMode; e.currentTarget.setAttribute('aria-pressed', String(depMode)); clearHl(); statusLine.textContent = depMode ? 'Dependency view: click a node. Purple tint: upstream. Blue tint: downstream.' : ''; } }, icon('deps'), 'Dependencies'),
      h('button', { class: 'btn', type: 'button', title: 'Download the current graph as SVG', onclick: () => exportSvg(opts.name || state.view) }, icon('download'), 'SVG'),
      h('button', { class: 'btn', type: 'button', title: 'Download the current graph as PNG', onclick: () => { if (!cy) return; const a = h('a', { href: cy.png({ full: true, scale: 2, bg: P.paper }), download: `vgnova-${opts.name || state.view}.png` }); a.click(); } }, icon('download'), 'PNG'));
    const wrap = h('div', { class: 'graph-wrap' }, tools, box, statusLine);

    const clearHl = () => { if (!cy) return; cy.elements().removeClass('faded hl upstream downstream'); };
    const layout = () => {
      if (!cy) return;
      const m = MODES[mode];
      const cfg = m === 'LR' || m === 'TB' || m === 'dagre' ? { name: 'dagre', rankDir: m === 'TB' ? 'TB' : 'LR', nodeSep: 18, rankSep: 70, edgeSep: 8 }
        : m === 'cose' ? { name: 'cose', nodeRepulsion: () => 6000, idealEdgeLength: () => 60, nodeOverlap: 12, gravity: 0.6, numIter: 1200, randomize: false, componentSpacing: 60 }
          : { name: m };
      cy.layout({ ...cfg, animate: false, fit: true, padding: 56 }).run();
    };
    requestAnimationFrame(() => {
      if (!window.cytoscape) { box.replaceWith(h('div', { class: 'state error' }, h('h2', { text: 'Graph library did not load' }), h('p', { text: 'vendor/cytoscape-3.34.4.min.js is missing. The tables on this page still list every item.' }))); return; }
      if (cy) cy.destroy();
      cy = window.cytoscape({ container: box, elements: elements(P), style: cyStyle(P), minZoom: 0.05, maxZoom: 3, boxSelectionEnabled: false });
      cy.scratch('_palette', P);
      layout();
      statusLine.textContent = `${cy.nodes().length} nodes, ${cy.edges().length} edges`;
      cy.on('tap', 'node', (e) => {
        const n = e.target; clearHl();
        if (depMode) {
          cy.elements().addClass('faded');
          n.removeClass('faded').addClass('hl');
          n.predecessors().removeClass('faded'); n.predecessors('node').addClass('upstream');
          n.successors().removeClass('faded'); n.successors('node').addClass('downstream');
          statusLine.textContent = `${n.data('id')}: ${n.predecessors('node').length} upstream, ${n.successors('node').length} downstream`;
        } else {
          cy.elements().addClass('faded');
          n.closedNeighborhood().removeClass('faded').addClass('hl');
        }
        const k = n.data('kind');
        if (k === 'component') inspect('component', n.id());
        else if (k === 'package') inspect('roadmap', n.id());
        else if (k === 'domain') { go('overview', { domain: n.id().slice(7) }); }
        else if (k === 'state' && opts.onState) opts.onState(n.id());
      });
      cy.on('tap', 'edge', (e) => {
        const ed = e.target; clearHl(); cy.elements().addClass('faded'); ed.removeClass('faded').addClass('hl'); ed.connectedNodes().removeClass('faded');
        if (ed.data('kind') === 'relationship') inspect('relationship', ed.id());
        else if (opts.onEdge) opts.onEdge(ed.data());
      });
      cy.on('tap', (e) => { if (e.target === cy) { clearHl(); statusLine.textContent = `${cy.nodes().length} nodes, ${cy.edges().length} edges`; } });
      if (state.sel && cy.getElementById(state.sel).nonempty()) { const n = cy.getElementById(state.sel); n.select(); cy.animate({ center: { eles: n }, zoom: 1.1 }, { duration: 0 }); }
    });
    return wrap;
  }

  // Our own SVG writer: the vendored Cytoscape build has no SVG export.
  function exportSvg(name) {
    if (!cy) return;
    const P = cy.scratch('_palette');
    const bb = cy.elements().boundingBox({ includeLabels: true });
    const pad = 24; const W = Math.ceil(bb.w + pad * 2); const Hh = Math.ceil(bb.h + pad * 2);
    const x = (v) => (v - bb.x1 + pad).toFixed(1); const y = (v) => (v - bb.y1 + pad).toFixed(1);
    const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const out = [`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${Hh}" width="${W}" height="${Hh}" font-family="system-ui, sans-serif">`,
      `<title>VG Nova ${esc(name)} graph, exported ${new Date().toISOString().slice(0, 10)} from data built ${esc(D.meta.generated_at.slice(0, 10))}</title>`,
      `<rect width="100%" height="100%" fill="${P.paper}"/>`,
      '<defs><marker id="a" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0 0L10 5L0 10z" fill="context-stroke"/></marker></defs>'];
    cy.edges().forEach((e) => {
      const s = e.sourceEndpoint(); const t = e.targetEndpoint(); const d = e.data();
      out.push(`<line x1="${x(s.x)}" y1="${y(s.y)}" x2="${x(t.x)}" y2="${y(t.y)}" stroke="${d.color}" stroke-width="1.4"${d.line === 'dashed' ? ' stroke-dasharray="5 4"' : ''} marker-end="url(#a)"${d.srcArrow === 'triangle' ? ' marker-start="url(#a)"' : ''}><title>${esc(d.id)}</title></line>`);
      if (d.label) { const m = e.midpoint(); out.push(`<text x="${x(m.x)}" y="${y(m.y)}" font-size="9" text-anchor="middle" fill="${P['ink-2']}">${esc(d.label)}</text>`); }
    });
    cy.nodes().forEach((n) => {
      const p = n.position(); const w = n.outerWidth(); const hh = n.outerHeight(); const d = n.data();
      out.push(`<g><title>${esc(d.id)}</title><rect x="${x(p.x - w / 2)}" y="${y(p.y - hh / 2)}" width="${w.toFixed(1)}" height="${hh.toFixed(1)}" rx="${d.shape === 'ellipse' ? (hh / 2).toFixed(1) : 6}" fill="${d.wash}" stroke="${d.color}" stroke-width="2"${d.border === 'dashed' ? ' stroke-dasharray="6 4"' : ''}/>`);
      const lines = String(d.label).split('\n');
      lines.forEach((ln, i) => out.push(`<text x="${x(p.x)}" y="${y(p.y + (i - (lines.length - 1) / 2) * 13 + 4)}" font-size="${i === 0 ? 11 : 9}" text-anchor="middle" fill="${i === 0 ? P.ink : P.muted}">${esc(ln)}</text>`));
      out.push('</g>');
    });
    out.push('</svg>');
    const blob = new Blob([out.join('\n')], { type: 'image/svg+xml' });
    const href = URL.createObjectURL(blob);
    const a = h('a', { href, download: `vgnova-${name}.svg` });
    document.body.append(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(href), 0);
  }
  window.VGNExportSvg = exportSvg;

  function componentGraph(view, extraOpts = {}) {
    return graphPanel((P) => {
      const g = G.build(view, D, state.f);
      const showLabels = view === 'erd';
      return [...g.nodes.map((c) => nodeEl(c, P)), ...g.edges.map((r) => edgeEl(r, P, showLabels))];
    }, { name: view, ...extraOpts });
  }

  // ------------------------------------------------------------------ shared component table
  function componentTable(list, extraCols = []) {
    const cols = [
      { key: 'name', label: 'Name', render: (c) => h('span', null, c.name || c.id, h('span', { class: 'sub mono', text: c.id })) },
      { key: 'type', label: 'Type', render: (c) => TYPE_LABEL[c.type] || c.type },
      { key: 'domain', label: 'Domain', render: (c) => DOMAIN_LABEL[c.domain] || c.domain },
      ...extraCols,
      { key: 'status', label: 'Status', sort: (c) => c.status?.visual, render: (c) => status(c.status?.visual, c.status?.marker || (c.canonical === 'legacy' ? 'legacy' : null)) },
      { key: 'gaps', label: 'Gaps', num: true, sort: (c) => (gapsOf.get(c.id) || []).length, render: (c) => (gapsOf.get(c.id) || []).length || '' },
    ];
    return table(cols, list, { onRow: (c) => inspect('component', c.id), rowClass: (c) => (G.isLegacy(c) ? 'is-legacy' : null), selected: (c) => state.sel === c.id, onClear: () => { state.f = {}; writeHash(true); render(); } });
  }

  // ------------------------------------------------------------------ views
  const VIEWS = [
    { id: 'overview', n: '01', title: 'Executive overview', group: 'Start', render: viewOverview },
    { id: 'plugins', n: '02', title: 'Plugin ecosystem', group: 'Platform', render: viewPlugins },
    { id: 'cpt', n: '03', title: 'Post types', group: 'Data model', render: viewCpt },
    { id: 'taxonomy', n: '04', title: 'Taxonomies', group: 'Data model', render: viewTaxonomy },
    { id: 'acf', n: '05', title: 'ACF inventory', group: 'Data model', render: viewAcf },
    { id: 'erd', n: '06', title: 'Entity relationships', group: 'Data model', render: viewErd },
    { id: 'identity', n: '07', title: 'Identity and Mense', group: 'Data model', render: viewIdentity },
    { id: 'journeys', n: '08', title: 'Journeys', group: 'Behaviour', render: viewJourneys },
    { id: 'lifecycles', n: '09', title: 'Lifecycles', group: 'Behaviour', render: viewLifecycles },
    { id: 'code', n: '10', title: 'Custom code', group: 'Platform', render: viewCode },
    { id: 'requirements', n: '11', title: 'Requirements coverage', group: 'Delivery', render: viewRequirements },
    { id: 'gaps', n: '12', title: 'Gap dashboard', group: 'Delivery', render: viewGaps },
    { id: 'legacy', n: '13', title: 'Redundancy and legacy', group: 'Delivery', render: viewLegacy },
    { id: 'roadmap', n: '14', title: 'Roadmap and next action', group: 'Delivery', render: viewRoadmap },
  ];

  function viewOverview(main) {
    const s = D.summary;
    main.append(head('01', 'VG Nova architecture explorer',
      'A dated, evidence-linked map of the Voelgoed consolidation: what exists, who owns it, how it connects and what remains. The business register, reconciliation register and Plane stay the authorities; this page is derived from them.',
      `Data built ${D.meta.generated_at.slice(0, 10)} from baseline ${String(D.meta.baseline_commit).slice(0, 10)}. Runtime evidence is mostly from the 2026-11-19 snapshot. Plane states observed ${D.plane.observed_at}. Counts below are counts of recorded items, never completion percentages.`));
    main.append(legend());

    const next = D.roadmap.find((p) => p.readiness === 'in_progress') || D.roadmap.find((p) => p.readiness === 'ready');
    if (next) main.append(nextActionPanel(next, true));

    const gapCounts = countBy(D.gaps, (g) => g.action);
    main.append(h('div', { class: 'tiles', role: 'list' },
      [['Components', s.components, 'plugins'], ['Relationships', s.relationships, 'erd'], ['Requirements', s.requirements, 'requirements'], ['Gaps and findings', s.gaps, 'gaps'], ['Legacy items', s.legacy, 'legacy'], ['Lifecycles', s.lifecycles, 'lifecycles'], ['Journeys', s.journeys, 'journeys'], ['Roadmap packages', s.roadmap, 'roadmap']]
        .map(([l, n, v]) => h('button', { class: 'tile', type: 'button', role: 'listitem', onclick: () => go(v) }, h('span', { class: 'figure num', text: n }), h('span', { class: 'lbl', text: l }))),
      h('button', { class: 'tile', type: 'button', role: 'listitem', onclick: () => go('gaps', { build: '1' }) }, h('span', { class: 'figure num', text: D.gaps.filter((g) => BUILD_ACTIONS.has(g.action)).length }), h('span', { class: 'lbl', text: 'Build work items' }), h('span', { class: 'hint', text: `CREATE ${gapCounts.CREATE || 0}, CONFIGURE ${gapCounts.CONFIGURE || 0}, CORRECT ${gapCounts.CORRECT || 0}, INTEGRATE ${gapCounts.INTEGRATE || 0}` }))));

    // Domain by layer matrix.
    const domainFilter = state.params.domain; const layerFilter = state.params.layer;
    const cells = new Map();
    for (const c of D.components) { const k = `${c.domain}|${c.layer}`; if (!cells.has(k)) cells.set(k, []); cells.get(k).push(c); }
    const usedLayers = LAYERS.filter((l) => D.components.some((c) => c.layer === l));
    const matrix = h('div', { class: 'table-wrap' }, h('table', { class: 'matrix' },
      h('caption', { class: 'visually-hidden', text: 'Components by domain and layer' }),
      h('thead', null, h('tr', null, h('th', { scope: 'col', text: 'Layer' }), DOMAINS.map((d) => h('th', { scope: 'col' }, h('button', { class: 'sort', type: 'button', onclick: () => setParam('domain', domainFilter === d ? '' : d) }, DOMAIN_LABEL[d]))))),
      h('tbody', null, usedLayers.map((l) => h('tr', null, h('th', { scope: 'row', text: LAYER_LABEL[l] }), DOMAINS.map((d) => {
        const xs = cells.get(`${d}|${l}`) || [];
        if (!xs.length) return h('td', { class: 'num' }, '');
        const by = countBy(xs, (c) => c.status?.visual || 'unknown');
        const tip = Object.entries(by).map(([v, n]) => `${VISUAL[v]}: ${n}`).join(', ');
        return h('td', null, h('button', { class: 'cell-btn', type: 'button', title: tip, 'aria-label': `${DOMAIN_LABEL[d]}, ${LAYER_LABEL[l]}: ${xs.length} items. ${tip}`, onclick: () => { state.params = { domain: d, layer: l }; writeHash(true); render(); } },
          h('span', { class: 'figure num', text: xs.length }),
          h('span', { class: 'bar', 'aria-hidden': 'true' }, Object.keys(VISUAL).filter((v) => by[v]).map((v) => h('span', { 'data-v': v, style: `flex:${by[v]}` })))));
      }))))));
    main.append(h('div', { class: 'panel' }, h('h2', { text: 'Components by domain and layer' }),
      h('p', { class: 'view-note', text: 'Each cell counts recorded components; the bar splits them by status. Select a cell to list them.' }), matrix));

    if (domainFilter || layerFilter) {
      const list = D.components.filter((c) => (!domainFilter || c.domain === domainFilter) && (!layerFilter || c.layer === layerFilter));
      main.append(h('div', { class: 'panel' }, h('h2', { text: `${domainFilter ? DOMAIN_LABEL[domainFilter] : 'All domains'}${layerFilter ? ', ' + LAYER_LABEL[layerFilter] : ''}` }),
        h('p', null, h('button', { class: 'btn quiet', type: 'button', onclick: () => { state.params = {}; writeHash(true); render(); } }, 'Clear selection')), componentTable(list)));
    }

    main.append(h('div', { class: 'grid-2' },
      h('div', { class: 'panel' }, h('h2', { text: 'How the domains connect' }), h('p', { class: 'view-note', text: 'Line weight is the number of recorded relationships between two domains. Select a domain to list its components.' }),
        graphPanel((P) => {
          const els = DOMAINS.map((d) => ({ group: 'nodes', data: { id: `domain:${d}`, kind: 'domain', label: `${DOMAIN_LABEL[d]}\n${D.components.filter((c) => c.domain === d).length} components`, shape: 'round-rectangle', color: P.accent, wash: P['accent-wash'], border: 'solid' } }));
          for (const e of G.domainGraph(D)) els.push({ group: 'edges', data: { id: `dd:${e.a}-${e.b}`, source: `domain:${e.a}`, target: `domain:${e.b}`, kind: 'domainlink', color: P['rule-2'], line: 'solid', srcArrow: 'none', label: String(e.n), w: Math.min(1 + Math.log2(e.n) * 1.3, 9) } });
          return els;
        }, { layout: 'circle', short: true, noDeps: true, name: 'domains', label: 'Domain connection graph' })),
      h('div', { class: 'panel' }, h('h2', { text: 'Actors' }), h('ul', null, D.components.filter((c) => c.type === 'actor').map((c) => h('li', null, ref('component', c.id, c.name), ' ', c.summary || ''))),
        h('h2', { text: 'Data checks' }),
        h('ul', null,
          h('li', { text: `Schema: ${D.validation?.schema || 'not recorded'}` }),
          h('li', { text: `Errors ${D.validation?.errors ?? '?'}, warnings ${D.validation?.warnings ?? '?'}, orphan components ${D.validation?.orphans ?? '?'}` }),
          h('li', { text: `${D.validation?.derivedEdges ?? 0} ownership edges derived from recorded owners; ${D.validation?.duplicates ?? 0} duplicate records merged` }),
          h('li', { text: `Fragments: ${D.fragments.map((f) => f.fragment).join(', ')}` })))));
  }

  function viewPlugins(main) {
    main.append(head('02', 'Plugin ecosystem and ownership', 'Installed plugins, themes, MU plugin, external services and what each one owns. Edges show ownership, dependency and integration as recorded in the sources.',
      'An active plugin is not completed functionality. Inspect a node for its native responsibility, data authority and gaps.'));
    main.append(filterBar({ internal: true, isolated: true }));
    main.append(legend());
    main.append(componentGraph('plugins'));
    const list = filteredComponents((c) => ['plugin', 'custom_plugin', 'mu_plugin', 'theme', 'wp_core', 'external', 'operation'].includes(c.type), true);
    main.append(h('h2', { class: 'panel-title', text: 'Ownership table' }));
    main.append(componentTable(list, [
      { key: 'native', label: 'Native responsibility', sort: (c) => c.details?.native_responsibility || '', render: (c) => h('span', { class: 'clamp', text: c.details?.native_responsibility || c.summary || '' }) },
      { key: 'authority', label: 'Data authority', sort: (c) => c.details?.data_authority || '', render: (c) => h('span', { class: 'clamp', text: c.details?.data_authority || (c.authority_for || []).join(', ') }) },
      { key: 'version', label: 'Version', render: (c) => h('span', { class: 'mono', text: c.version || '' }) },
    ]));
  }

  function viewCpt(main) {
    main.append(head('03', 'Custom post type architecture', 'Registered post types with their taxonomies, ACF field groups and Bricks templates. Internal plugin types are hidden until you ask for them.',
      'An existing post type is not an accepted business model. Record counts are dated snapshots.'));
    main.append(filterBar({ internal: true, isolated: true }));
    main.append(legend());
    main.append(componentGraph('cpt'));
    const list = filteredComponents((c) => c.type === 'cpt');
    main.append(h('h2', { text: 'Post types' }));
    main.append(componentTable(list, [
      { key: 'slug', label: 'Slug', sort: (c) => c.details?.slug, render: (c) => h('span', { class: 'mono', text: c.details?.slug || '' }) },
      { key: 'owner', label: 'Registered by', sort: (c) => c.details?.registration_owner || '', render: (c) => c.details?.registration_owner || c.owner || '' },
      { key: 'public', label: 'Public', render: (c) => (c.details?.public === true ? 'Yes' : c.details?.public === false ? 'No' : 'Unknown') },
      { key: 'records', label: 'Records', num: true, sort: (c) => Number(c.details?.record_count) || 0, render: (c) => (c.details?.record_count ?? '') + (c.details?.record_count_date ? '' : '') },
      { key: 'urls', label: 'URLs', render: (c) => h('span', { class: 'mono', text: [c.details?.archive_url, c.details?.single_url].filter(Boolean).join(' and ') }) },
    ]));
  }

  function termTree(terms, depth = 0, open = false) {
    if (!terms || !terms.length) return null;
    return h('ul', { class: depth ? null : 'tree' }, terms.map((t) => {
      const kids = t.children && t.children.length;
      const label = [h('span', { class: depth === 0 ? 'root-term' : null, text: t.name }), h('span', { class: 'slug', text: t.slug })];
      return h('li', null, kids ? h('details', { open: open ? true : null }, h('summary', null, label, ` (${t.children.length})`), termTree(t.children, depth + 1)) : label);
    }));
  }
  function viewTaxonomy(main) {
    const topic = comp.get('tax:content_topic');
    const cat = comp.get('tax:content_category');
    main.append(head('04', 'Taxonomy tree', 'The canonical content_topic taxonomy with its seven roots, the legacy content_category taxonomy and every other registered taxonomy.',
      'Owned by Voelgoed Platform Core: content_topic is the one approved exception to ACF-owned taxonomy registration.'));
    if (topic) {
      const roots = topic.details?.terms || [];
      main.append(h('div', { class: 'grid-2' },
        h('div', { class: 'panel' }, h('h2', null, 'content_topic ', status(topic.status?.visual)),
          h('p', { class: 'view-note', text: `${roots.length} roots, ${topic.details?.term_count ?? '?'} terms, ${topic.details?.assignment_count ?? '?'} recorded assignments (snapshot ${topic.observed_at || 'undated'}).` }),
          termTree(roots, 0, false), h('p', null, ref('component', topic.id, 'Inspect content_topic'))),
        h('div', { class: 'panel' }, h('h2', { text: 'Primary, direct and effective topics' }),
          h('dl', { class: 'deflist' },
            h('dt', null, h('b', { text: 'Direct Topic' })), h('dd', { text: 'A term assigned directly to the object. WordPress term relationships are the only source of Topic membership.' }),
            h('dt', null, h('b', { text: 'Primary Topic' })), h('dd', { text: 'One term ID stored in _vg_primary_content_topic. It must also be a Direct Topic.' }),
            h('dt', null, h('b', { text: 'Secondary Topics' })), h('dd', { text: 'The Direct Topics minus the valid Primary.' }),
            h('dt', null, h('b', { text: 'Effective Topics' })), h('dd', { text: 'Direct Topics plus their deduplicated ancestors, computed at read time. No extra relationships are stored.' }),
            h('dt', null, h('b', { text: 'People' })), h('dd', { text: 'Person and Medewerker carry Direct and Effective Topics for expertise and no Primary Topic.' })),
          h('p', { class: 'view-note', text: 'Source: the content_topic record, reconciliation register §5.4 and the content topic role architecture.' }),
          evidence(topic.evidence.slice(0, 3)),
          cat ? h('div', { class: 'callout warn' }, h('p', null, h('b', { text: 'Legacy: content_category. ' }), 'It stays attached to live content until its terms, relationships and consumers pass the decommission gates. Leefstyl and its children are commercial classifications, not Topic pillars.'), h('p', null, ref('component', cat.id, 'Inspect content_category'), ' ', (legOf.get(cat.id) || []).map((l) => ref('legacy', l.id)))) : null)));
    }
    const list = filteredComponents((c) => c.type === 'taxonomy', state.f.internal);
    main.append(filterBar({ internal: true, noOrigin: true, count: `${list.length} taxonomies` }));
    const byKind = countBy(list, (c) => c.details?.kind || 'unknown');
    main.append(h('p', { class: 'view-note', text: `By kind: ${Object.entries(byKind).map(([k, n]) => `${k.replace(/_/g, ' ')} ${n}`).join(', ')}` }));
    main.append(componentTable(list, [
      { key: 'slug', label: 'Slug', sort: (c) => c.details?.slug, render: (c) => h('span', { class: 'mono', text: c.details?.slug || '' }) },
      { key: 'kind', label: 'Kind', sort: (c) => c.details?.kind || '', render: (c) => (c.details?.kind || '').replace(/_/g, ' ') },
      { key: 'terms', label: 'Terms', num: true, sort: (c) => Number(c.details?.term_count) || 0, render: (c) => c.details?.term_count ?? '' },
      { key: 'attached', label: 'Attached to', render: (c) => h('span', { class: 'clamp mono', text: (c.details?.attached_to || []).map((x) => x.replace('cpt:', '')).join(', ') }) },
    ]));
    const withTerms = list.filter((c) => c.id !== 'tax:content_topic' && (c.details?.terms || []).length);
    if (withTerms.length) main.append(h('div', { class: 'panel' }, h('h2', { text: 'Term trees' }), withTerms.map((c) => h('details', null, h('summary', null, `${c.name} `, h('span', { class: 'slug mono', text: c.details.slug }), ` (${c.details.terms.length} top-level)`), termTree(c.details.terms)))));
  }

  function viewAcf(main) {
    const groups = D.components.filter((c) => c.type === 'acf_group');
    const opts = D.components.filter((c) => c.type === 'options_page');
    const fieldTotal = groups.reduce((n, g) => n + (g.details?.fields || []).length, 0);
    main.append(head('05', 'ACF inventory', 'Field groups, options pages and every field definition, with relationship targets and bidirectional pairs.',
      'Source labels for some groups disagree between ACF JSON and the database. This view shows both and does not pick one.'));
    main.append(h('div', { class: 'tiles' },
      h('div', { class: 'tile' }, h('span', { class: 'figure num', text: groups.length }), h('span', { class: 'lbl', text: 'Field groups' }), h('span', { class: 'hint', text: 'Historical inventory: 28' })),
      h('div', { class: 'tile' }, h('span', { class: 'figure num', text: fieldTotal }), h('span', { class: 'lbl', text: 'Field definitions' }), h('span', { class: 'hint', text: 'Historical inventory: 247' })),
      h('div', { class: 'tile' }, h('span', { class: 'figure num', text: opts.length }), h('span', { class: 'lbl', text: 'Options pages' })),
      h('div', { class: 'tile' }, h('span', { class: 'figure num', text: groups.filter((g) => (g.details?.discrepancies || []).length).length }), h('span', { class: 'lbl', text: 'Groups with recorded discrepancies' }))));
    if (groups.length !== 28 || fieldTotal !== 247) main.append(h('div', { class: 'callout warn' }, h('p', { text: `Reconciliation: this dataset holds ${groups.length} groups and ${fieldTotal} fields against the historical 28 and 247. Check the ACF fragment notes.` })));
    const list = [...groups, ...opts].filter((c) => G.passes(c, { ...state.f, internal: true }));
    main.append(filterBar({ noOrigin: true, count: `${list.length} groups and pages` }));
    const selected = state.params.group ? comp.get(state.params.group) : null;
    main.append(componentTable(list, [
      { key: 'key', label: 'Key', sort: (c) => c.details?.key, render: (c) => h('span', { class: 'mono', text: c.details?.key || '' }) },
      { key: 'location', label: 'Location', render: (c) => h('span', { class: 'mono clamp', text: c.details?.location || '' }) },
      { key: 'fields', label: 'Fields', num: true, sort: (c) => (c.details?.fields || []).length, render: (c) => (c.details?.fields || []).length || '' },
      { key: 'source', label: 'Source', sort: (c) => c.details?.source_classification || '', render: (c) => h('span', null, c.details?.source_classification || '', c.details?.repo_json_source ? h('span', { class: 'sub mono', text: c.details.repo_json_source }) : null) },
    ]));
    // Field inspector for the chosen group.
    main.append(h('div', { class: 'panel', id: 'field-inspector' }, h('h2', { text: selected ? `Fields in ${selected.name}` : 'Field inspector' }),
      h('label', null, 'Group ', h('select', { onchange: (e) => setParam('group', e.target.value) }, h('option', { value: '', text: 'Choose a field group' }), [...groups, ...opts].map((g) => h('option', { value: g.id, selected: selected?.id === g.id ? true : null, text: `${g.name} (${(g.details?.fields || []).length})` })))),
      selected ? fieldTable(selected) : h('p', { class: 'view-note', text: 'Choose a group, select a row above, or search for an exact field name or key.' })));
  }
  function fieldTable(g) {
    const fields = g.details?.fields || [];
    const disc = g.details?.discrepancies || [];
    return h('div', null,
      disc.length ? h('div', { class: 'callout warn' }, disc.map((d) => h('p', { text: d }))) : null,
      table([
        { key: 'name', label: 'Name', render: (f) => h('span', null, h('span', { class: 'mono', text: f.name }), h('span', { class: 'sub', text: f.label })) },
        { key: 'key', label: 'Key', render: (f) => h('span', { class: 'mono', text: f.key }) },
        { key: 'type', label: 'Type' },
        { key: 'targets', label: 'Targets', render: (f) => (f.targets || []).map((t) => (comp.has(t) ? ref('component', t) : h('span', { class: 'mono', text: t }))) },
        { key: 'bidirectional', label: 'Bidirectional', render: (f) => h('span', { class: 'mono', text: f.bidirectional || '' }) },
        { key: 'rules', label: 'Rules', nosort: true, render: (f) => [f.required ? 'required' : null, f.multiple ? 'multiple' : null, f.min !== undefined && f.min !== 'UNKNOWN' ? `min ${f.min}` : null, f.max !== undefined && f.max !== 'UNKNOWN' ? `max ${f.max}` : null, f.return_format ? `returns ${f.return_format}` : null].filter(Boolean).join(', ') },
      ], fields, { empty: 'This group has no recorded fields.', rowClass: (f) => (state.params.field && (f.name === state.params.field || f.key === state.params.field) ? 'hit' : null), selected: (f) => state.params.field && (f.name === state.params.field || f.key === state.params.field) }),
      h('p', null, ref('component', g.id, `Inspect ${g.name}`)));
  }

  function viewErd(main) {
    main.append(head('06', 'Entity relationship diagram', 'Post types, logical entities, taxonomies and storage, joined by the mechanism that actually stores each link: ACF post meta, taxonomy assignment, post parent or a plugin table.',
      'No SQL foreign keys are implied. WordPress links records through meta values and term relationships; edge labels name the mechanism and cardinality.'));
    main.append(filterBar({ isolated: true }));
    main.append(legend());
    main.append(componentGraph('erd'));
    const g = G.build('erd', D, state.f);
    main.append(h('h2', { text: 'Relationships in this view' }));
    main.append(relTable(g.edges));
  }
  function relTable(rels) {
    return table([
      { key: 'source', label: 'From', render: (r) => ref('component', r.source, comp.get(r.source)?.name || r.source) },
      { key: 'type', label: 'Relation', render: (r) => r.type.replace(/_/g, ' ') },
      { key: 'target', label: 'To', render: (r) => ref('component', r.target, comp.get(r.target)?.name || r.target) },
      { key: 'mechanism', label: 'Mechanism', render: (r) => r.mechanism.replace(/_/g, ' ') },
      { key: 'cardinality', label: 'Cardinality', render: (r) => r.cardinality || '' },
      { key: 'status', label: 'Status', sort: (r) => r.status?.visual, render: (r) => status(r.status?.visual, r.status?.marker) },
    ], rels, { onRow: (r) => inspect('relationship', r.id) });
  }

  function viewIdentity(main) {
    const person = comp.get('ident:canonical-person');
    main.append(head('07', 'Identity and Mense', 'Accounts, customers, members, learners, attendees and the public Person (Mense) model, and how each identity links to the others.'));
    main.append(h('div', { class: 'callout' },
      h('p', null, h('b', { text: 'A customer is not a public Person. ' }), 'Contributors, including once-off participants, are represented through the shared Mense identity model. That does not turn every customer, WordPress user, supplier contact or employee into a contributor, and a customer account does not create a public Person profile.'),
      h('p', { class: 'view-note', text: 'Business register MP-01 / F-41 (L1084); canonical Person record linkage note.' })));
    main.append(legend());
    main.append(componentGraph('identity', { short: false }));
    const roles = ['primary_author', 'additional_authors', 'expert_contributors', 'reviewed_by', 'lead_instructor', 'additional_instructors', 'experts'];
    const roleRels = roles.map((r) => D.relationships.find((x) => x.id.includes(`--${r}--`))).filter(Boolean);
    main.append(h('div', { class: 'grid-2' },
      h('div', { class: 'panel' }, h('h2', { text: 'The seven Article and Course role mappings' }),
        h('p', { class: 'view-note', text: 'Simple relationships stay simple: ACF bidirectional fields between Article or Course and Person, presented through Bricks Query Loops. Counts are fixture-level evidence, not real content.' }),
        table([
          { key: 'role', label: 'Role', render: (r) => r.id.split('--')[1].replace(/_/g, ' ') },
          { key: 'source', label: 'On', render: (r) => (r.source === 'cpt:post' ? 'Article' : 'Course') },
          { key: 'cardinality', label: 'Cardinality' },
          { key: 'mechanism', label: 'Storage', render: (r) => r.mechanism.replace(/_/g, ' ') },
          { key: 'status', label: 'Status', render: (r) => status(r.status?.visual) },
          { key: 'note', label: 'Evidence note', render: (r) => r.note || '' },
        ], roleRels, { onRow: (r) => inspect('relationship', r.id) })),
      h('div', { class: 'panel' }, h('h2', { text: 'Why Event Participation and Product Contribution stay separate' }),
        h('p', { text: 'Both are rich relationship domains. The relationship itself carries a role, display order and its own lifecycle, so a plain bidirectional field cannot hold it.' }),
        h('ul', null,
          h('li', null, ref('component', 'cpt:event_participation', 'Event Participation'), ' links a Person to a Tickera event with an event role, order and lifecycle.'),
          h('li', null, ref('component', 'cpt:product_contribution', 'Product Contribution'), ' links a Person to a WooCommerce product with a contextual product role.'),
          h('li', { text: 'They answer different questions about different providers, so merging them would mix ticketing and commerce lifecycles. Product Contribution must not be used to infer Course instructors.' })),
        h('p', { class: 'view-note', text: 'AGENTS.md native-first policy §8 and §13; reconciliation register §5.4. Both types held 0 records at the 2026-11-19 snapshot.' }),
        person ? h('p', null, ref('component', person.id, 'Inspect the canonical Person identity')) : null)));
    const idents = D.components.filter((c) => c.type === 'identity');
    main.append(h('h2', { text: 'Identity records' }));
    main.append(table([
      { key: 'name', label: 'Identity', render: (c) => h('span', null, c.name, h('span', { class: 'sub mono', text: c.id })) },
      { key: 'storage', label: 'Storage', render: (c) => c.details?.storage || '' },
      { key: 'owner', label: 'Owner', render: (c) => c.details?.owner || c.owner || '' },
      { key: 'linkage', label: 'Linkage', render: (c) => h('span', { class: 'clamp', text: c.details?.linkage || '' }) },
      { key: 'policy', label: 'Linkage policy', render: (c) => c.details?.linkage_policy || '' },
      { key: 'status', label: 'Status', render: (c) => status(c.status?.visual) },
    ], idents, { onRow: (c) => inspect('component', c.id) }));
  }

  function viewJourneys(main) {
    main.append(head('08', 'Journey maps', 'Nine end-to-end journeys. Each step shows the components involved and its evidence status; each link shows whether the hand-off between steps was verified.',
      'A stored relationship is not a verified journey. A dashed link means the hand-off is unverified.'));
    main.append(legend(h('span', null, 'Solid green link: hand-off verified')));
    for (const j of D.journeys) {
      const tmap = new Map(j.transitions.map((t) => [`${t.from}|${t.to}`, t]));
      const steps = j.steps.map((s, i) => {
        const nxt = j.steps[i + 1];
        const t = nxt ? tmap.get(`${s.id}|${nxt.id}`) : null;
        return h('button', { class: 'step', type: 'button', 'data-v': s.status, onclick: () => inspect('step', `${j.id}::${s.id}`) },
          h('span', { class: 'label', text: s.label }), status(s.status), s.note ? h('span', { class: 'note', text: s.note }) : null,
          nxt ? h('span', { class: 'link', 'data-ok': t?.verified || 'UNKNOWN', title: `Hand-off to ${nxt.label}: ${EVID_LABEL[t?.verified || 'UNKNOWN']}` }) : null);
      });
      main.append(h('div', { class: 'panel', id: j.id }, h('h2', null, j.name, ' ', h('button', { class: 'btn quiet', type: 'button', onclick: () => inspect('journey', j.id) }, 'Details')),
        j.summary ? h('p', { class: 'view-note', text: j.summary }) : null, h('div', { class: 'steps' }, steps)));
    }
  }

  function viewLifecycles(main) {
    const id = state.params.lc || [...D.lifecycles].sort((a, b) => b.transitions.length - a.transitions.length)[0]?.id;
    const lc = lcById.get(id);
    main.append(head('09', 'Lifecycle state diagrams', 'States, transitions, guards and side effects for each domain lifecycle. Placeholders mark lifecycles the sources name but do not yet define.',
      'Transition status shows the evidence: verified, implemented but unverified, unverified, unresolved policy or proposed.'));
    const pick = h('label', null, 'Lifecycle ', h('select', { onchange: (e) => setParam('lc', e.target.value) }, D.lifecycles.map((l) => h('option', { value: l.id, selected: l.id === id ? true : null, text: `${l.id} ${l.name} (${l.states.length} states, ${l.transitions.length} transitions)` }))));
    main.append(h('div', { class: 'filters' }, pick, h('span', { class: 'count', text: `${D.lifecycles.filter((l) => l.transitions.length).length} of ${D.lifecycles.length} have recorded transitions` })));
    if (!lc) { main.append(emptyState('No lifecycle recorded.')); return; }
    const tColor = { verified: 'verified', implemented_unverified: 'implemented', unverified: 'unknown', unresolved_policy: 'decision', proposed: 'unknown' };
    main.append(h('div', { class: 'panel' }, h('h2', null, `${lc.name} `, h('span', { class: 'view-note', text: `${lc.state_kind.replace(/_/g, ' ')} states${lc.provider ? ', provider ' + lc.provider : ''}` })),
      lc.summary ? h('p', { text: lc.summary }) : null,
      lc.transitions.length ? graphPanel((P) => [
        ...lc.states.map((s) => ({ group: 'nodes', data: { id: s.id, kind: 'state', label: s.label + (s.terminal ? '\n(terminal)' : ''), shape: 'round-rectangle', color: s.terminal ? P['ink-2'] : P.accent, wash: s.terminal ? P['paper-2'] : P['accent-wash'], border: s.kind === 'proposed' ? 'dashed' : 'solid' } })),
        ...lc.transitions.map((t, i) => ({ group: 'edges', data: { id: `t${i}`, source: t.from, target: t.to, kind: 'transition', idx: i, color: P[tColor[t.status] || 'unknown'], line: ['unverified', 'proposed', 'unresolved_policy'].includes(t.status) ? 'dashed' : 'solid', srcArrow: 'none', label: t.trigger ? short(t.trigger, 26) : t.status.replace(/_/g, ' ') } })),
      ], { short: true, noDeps: true, layout: 'dagre', name: `lifecycle-${lc.id}`, onEdge: (d) => inspect('transition', `${lc.id}::${d.idx}`) })
        : h('div', { class: 'state' }, h('h2', { text: 'No transitions recorded' }), h('p', { text: `The sources name ${lc.states.length === 1 ? 'this lifecycle' : 'these states'} without defining transitions. States: ${lc.states.map((s) => s.label).join(', ')}.` })),
      (lc.unresolved || []).length ? h('div', { class: 'callout' }, h('p', null, h('b', { text: 'Unresolved: ' })), h('ul', null, lc.unresolved.map((u) => h('li', { text: u })))) : null,
      evidence(lc.evidence)));
    if (lc.transitions.length) {
      main.append(h('h2', { text: 'Transitions' }));
      main.append(table([
        { key: 'from', label: 'From' }, { key: 'to', label: 'To' },
        { key: 'status', label: 'Evidence', render: (t) => status(tColor[t.status] || 'unknown').appendChild(document.createTextNode('')) && h('span', null, status(tColor[t.status] || 'unknown'), h('span', { class: 'sub', text: t.status.replace(/_/g, ' ') })) },
        { key: 'trigger', label: 'Trigger', render: (t) => t.trigger || '' },
        { key: 'guards', label: 'Guards', render: (t) => h('span', { class: 'clamp', text: t.guards || '' }) },
        { key: 'side_effects', label: 'Side effects', render: (t) => h('span', { class: 'clamp', text: t.side_effects || '' }) },
      ], lc.transitions.map((t, i) => ({ ...t, _i: i })), { onRow: (t) => inspect('transition', `${lc.id}::${t._i}`) }));
    }
  }

  function viewCode(main) {
    main.append(head('10', 'Custom code', 'Platform Core modules, Voelgoed Member Perks, FluentSnippets, the MU plugin and the child theme. Runtime-only code, with no counterpart in the repository, is flagged.',
      'A merged source file is not runtime proof. Parity values come from the dated source and runtime comparison.'));
    const runtimeOnly = state.params.runtimeOnly === '1';
    main.append(filterBar({ noOrigin: true, isolated: true, extra: h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: runtimeOnly ? true : null, onchange: (e) => setParam('runtimeOnly', e.target.checked ? '1' : '') }), 'Runtime-only code only') }));
    main.append(legend());
    main.append(componentGraph('code'));
    const isRuntimeOnly = (c) => c.details?.parity === 'RUNTIME_ONLY' || c.details?.source_location === 'runtime-only' || c.details?.runtime_location_class === 'runtime-only';
    const list = filteredComponents((c) => G.VIEW_NODES.code(c) && (!runtimeOnly || isRuntimeOnly(c)), true);
    main.append(h('p', { class: 'view-note', text: `${D.components.filter((c) => G.VIEW_NODES.code(c) && isRuntimeOnly(c)).length} runtime-only items recorded.` }));
    main.append(componentTable(list, [
      { key: 'location', label: 'Source location', sort: (c) => c.details?.source_location || '', render: (c) => h('span', { class: 'mono clamp', text: c.details?.source_location || '' }) },
      { key: 'runtime', label: 'Runtime location', sort: (c) => c.details?.runtime_location_class || '', render: (c) => c.details?.runtime_location_class || '' },
      { key: 'parity', label: 'Parity', sort: (c) => c.details?.parity || '', render: (c) => h('span', { class: isRuntimeOnly(c) ? 'st' : null, 'data-v': isRuntimeOnly(c) ? 'missing' : null, text: (c.details?.parity || 'UNKNOWN').replace(/_/g, ' ').toLowerCase() }) },
      { key: 'hook', label: 'Hook mechanism', render: (c) => h('span', { class: 'mono clamp', text: c.details?.hook_mechanism || '' }) },
    ]));
  }

  function viewRequirements(main) {
    main.append(head('11', 'Requirements coverage', 'Owner-confirmed business requirements and their implementation coverage, traced to the components that support them.',
      'Coverage is a recorded classification per requirement, not a percentage. Unresolved items need an owner decision.'));
    const COV = ['covered_verified', 'implemented_unverified', 'partial', 'gap', 'decision', 'deferred', 'not_started', 'unknown'];
    const COV_V = { covered_verified: 'verified', implemented_unverified: 'implemented', partial: 'partial', gap: 'missing', decision: 'decision', deferred: 'unknown', not_started: 'missing', unknown: 'unknown' };
    const cov = state.params.coverage; const conf = state.params.confirmation;
    const list = D.requirements.filter((r) => (!state.f.domain || r.domain === state.f.domain) && (!cov || r.coverage === cov) && (!conf || r.confirmation === conf));
    // Matrix: domain x coverage.
    main.append(h('div', { class: 'table-wrap' }, h('table', { class: 'matrix' }, h('caption', { class: 'visually-hidden', text: 'Requirements by domain and coverage' }),
      h('thead', null, h('tr', null, h('th', { scope: 'col', text: 'Domain' }), COV.map((c) => h('th', { scope: 'col', class: 'num' }, status(COV_V[c]).lastChild && c.replace(/_/g, ' '))))),
      h('tbody', null, DOMAINS.filter((d) => D.requirements.some((r) => r.domain === d)).map((d) => h('tr', null, h('th', { scope: 'row', text: DOMAIN_LABEL[d] }), COV.map((c) => {
        const n = D.requirements.filter((r) => r.domain === d && r.coverage === c).length;
        return h('td', { class: 'num' }, n ? h('button', { class: 'sort', type: 'button', onclick: () => { state.f = { domain: d }; state.params = { coverage: c }; writeHash(true); render(); } }, String(n)) : '');
      })))))));
    main.append(h('div', { class: 'filters' },
      h('label', null, 'Domain', h('select', { onchange: (e) => setFilter('domain', e.target.value) }, h('option', { value: '', text: 'All' }), DOMAINS.map((d) => h('option', { value: d, selected: state.f.domain === d ? true : null, text: DOMAIN_LABEL[d] })))),
      h('label', null, 'Coverage', h('select', { onchange: (e) => setParam('coverage', e.target.value) }, h('option', { value: '', text: 'All' }), COV.map((c) => h('option', { value: c, selected: cov === c ? true : null, text: c.replace(/_/g, ' ') })))),
      h('label', null, 'Confirmation', h('select', { onchange: (e) => setParam('confirmation', e.target.value) }, h('option', { value: '', text: 'All' }), ['owner_confirmed', 'partially_confirmed', 'unresolved', 'superseded'].map((c) => h('option', { value: c, selected: conf === c ? true : null, text: c.replace(/_/g, ' ') })))),
      h('span', { class: 'count', text: `${list.length} of ${D.requirements.length}` })));
    main.append(table([
      { key: 'id', label: 'ID', render: (r) => h('span', { class: 'mono', text: r.id }) },
      { key: 'title', label: 'Requirement', render: (r) => h('span', null, r.title, h('span', { class: 'sub', text: DOMAIN_LABEL[r.domain] })) },
      { key: 'confirmation', label: 'Confirmation', render: (r) => r.confirmation.replace(/_/g, ' ') },
      { key: 'coverage', label: 'Coverage', render: (r) => h('span', null, status(COV_V[r.coverage]), h('span', { class: 'sub', text: r.coverage.replace(/_/g, ' ') })) },
      { key: 'provider', label: 'Provider', render: (r) => h('span', { class: 'clamp', text: r.provider || '' }) },
      { key: 'gap', label: 'Remaining gap', render: (r) => h('span', { class: 'clamp', text: r.gap || '' }) },
    ], list, { onRow: (r) => inspect('requirement', r.id), selected: (r) => state.sel === r.id, onClear: () => { state.f = {}; state.params = {}; writeHash(true); render(); } }));
  }

  function viewGaps(main) {
    const p = state.params;
    const build = p.build === '1';
    const counts = countBy(D.gaps, (g) => g.action);
    main.append(head('12', 'Gap dashboard', 'Every finding from the registers and evaluation, classified by the action it needs. Use the build filter to see only work that changes the system.',
      'CREATE needs recorded evidence that native WordPress, Bricks, ACF and plugin capability is insufficient. VERIFY means behaviour may already work and needs proof.'));
    main.append(h('div', { class: 'tiles', role: 'group', 'aria-label': 'Filter by action' }, ACTIONS.map((a) => h('button', {
      class: 'tile', type: 'button', 'aria-pressed': p.action === a ? 'true' : 'false', onclick: () => { state.params = { ...p, action: p.action === a ? '' : a, build: '' }; writeHash(true); render(); },
    }, h('span', { class: 'figure num', text: counts[a] || 0 }), h('span', { class: 'lbl', text: a }), h('span', { class: 'hint', text: ACTION_HINT[a] })))));
    if (!counts.CREATE) main.append(h('div', { class: 'callout' }, h('p', null, h('b', { text: 'No CREATE items. ' }), 'No source records evidence that native tools are insufficient for any open gap, so no new custom subsystem is justified at this snapshot. Build work is configuration, correction and integration of what exists.')));
    let list = D.gaps.filter((g) => (!build || BUILD_ACTIONS.has(g.action)) && (!p.action || g.action === p.action) && (!state.f.domain || g.domain === state.f.domain) && (!p.severity || (g.severity || 'unrated') === p.severity) && (!p.q || `${g.id} ${g.title} ${g.description || ''}`.toLowerCase().includes(p.q.toLowerCase())));
    main.append(h('div', { class: 'filters' },
      h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: build ? true : null, onchange: (e) => { state.params = { ...p, build: e.target.checked ? '1' : '', action: '' }; writeHash(true); render(); } }), h('b', { text: 'What still needs to be built?' })),
      h('label', null, 'Domain', h('select', { onchange: (e) => setFilter('domain', e.target.value) }, h('option', { value: '', text: 'All' }), DOMAINS.map((d) => h('option', { value: d, selected: state.f.domain === d ? true : null, text: DOMAIN_LABEL[d] })))),
      h('label', null, 'Severity', h('select', { onchange: (e) => setParam('severity', e.target.value) }, h('option', { value: '', text: 'All' }), ['blocker', 'high', 'medium', 'low', 'unrated'].map((s) => h('option', { value: s, selected: p.severity === s ? true : null, text: s })))),
      h('label', null, 'Text', h('input', { type: 'text', value: p.q || '', placeholder: 'Filter gaps', onchange: (e) => setParam('q', e.target.value) })),
      h('span', { class: 'count', text: `${list.length} of ${D.gaps.length}` })));
    if (build) main.append(h('p', { class: 'view-note', text: 'Build work: CREATE, CONFIGURE, CORRECT and INTEGRATE. VERIFY, DECIDE and RECONCILE items gate this work but do not themselves change the system.' }));
    list = list.sort((a, b) => (SEVERITY_ORDER[a.severity] ?? 4) - (SEVERITY_ORDER[b.severity] ?? 4));
    main.append(table([
      { key: 'id', label: 'ID', render: (g) => h('span', { class: 'mono', text: g.id }) },
      { key: 'action', label: 'Action' },
      { key: 'severity', label: 'Severity', sort: (g) => SEVERITY_ORDER[g.severity] ?? 4, render: (g) => g.severity || 'unrated' },
      { key: 'title', label: 'Gap', render: (g) => h('span', null, g.title, g.description ? h('span', { class: 'sub clamp', text: g.description }) : null) },
      { key: 'domain', label: 'Domain', render: (g) => DOMAIN_LABEL[g.domain] || g.domain },
      { key: 'plane', label: 'Plane', nosort: true, render: (g) => (g.plane || []).slice(0, 3).map((id) => h('span', null, planeLink(id), ' ')) },
    ], list, { onRow: (g) => inspect('gap', g.id), selected: (g) => state.sel === g.id, empty: 'No gaps match. Clear the action or text filter.', onClear: () => { state.f = {}; state.params = {}; writeHash(true); render(); } }));
  }

  function viewLegacy(main) {
    const disp = state.params.disposition;
    const counts = countBy(D.legacy, (l) => l.disposition);
    main.append(head('13', 'Redundancy and legacy explorer', 'Every legacy and overlapping item from the decommission register: what replaces it, who still consumes it, what blocks removal and where it sits in the eight-step lifecycle.',
      'Remove legacy only after the replacement and every consumer are verified. Nothing here authorises deletion.'));
    main.append(h('div', { class: 'tiles' }, Object.entries(counts).sort((a, b) => b[1] - a[1]).map(([d, n]) => h('button', { class: 'tile', type: 'button', 'aria-pressed': disp === d ? 'true' : 'false', onclick: () => setParam('disposition', disp === d ? '' : d) }, h('span', { class: 'figure num', text: n }), h('span', { class: 'lbl', text: d })))));
    const list = D.legacy.filter((l) => !disp || l.disposition === disp);
    main.append(h('p', { class: 'view-note', text: `Lifecycle ruler: ${LEGACY_STAGES.map((s) => s.replace(/_/g, ' ')).join(', ')}. Filled steps are complete; the amber step is the current stage.` }));
    main.append(table([
      { key: 'id', label: 'ID', render: (l) => h('span', { class: 'mono', text: l.id }) },
      { key: 'legacy_item', label: 'Legacy item', render: (l) => h('span', null, l.legacy_item, h('span', { class: 'sub', text: l.canonical_replacement ? `Replacement: ${l.canonical_replacement}` : '' })) },
      { key: 'disposition', label: 'Disposition' },
      { key: 'lifecycle_stage', label: 'Stage', sort: (l) => LEGACY_STAGES.indexOf(l.lifecycle_stage), render: (l) => {
        const i = LEGACY_STAGES.indexOf(l.lifecycle_stage);
        return h('span', null, h('span', { class: 'ruler', role: 'img', 'aria-label': `Stage: ${(l.lifecycle_stage || 'unknown').replace(/_/g, ' ')}` }, LEGACY_STAGES.map((s, k) => h('span', { class: i < 0 ? null : k < i ? 'done' : k === i ? 'here' : null }))), h('span', { class: 'sub', text: (l.lifecycle_stage || 'unknown').replace(/_/g, ' ') }));
      } },
      { key: 'consumers', label: 'Consumers', render: (l) => h('span', { class: 'clamp', text: (l.consumers || []).join(', ') }) },
      { key: 'blockers', label: 'Blockers', render: (l) => h('span', { class: 'clamp', text: Array.isArray(l.blockers) ? l.blockers.join('; ') : l.blockers || '' }) },
    ], list, { onRow: (l) => inspect('legacy', l.id), selected: (l) => state.sel === l.id }));
    const overlaps = D.gaps.filter((g) => g.action === 'RECONCILE');
    main.append(h('div', { class: 'panel' }, h('h2', { text: `Overlaps and conflicting records (${overlaps.length} RECONCILE items)` }),
      h('ul', null, overlaps.slice(0, 80).map((g) => h('li', null, ref('gap', g.id), ' ', g.title)))));
  }

  function nextActionPanel(p, compact) {
    return h('div', { class: 'panel next' },
      h('h2', { text: 'Next action' }),
      h('p', null, h('span', { class: 'figure', text: p.id }), ' ', h('b', { text: p.name })),
      h('dl', null,
        h('dt', { text: 'Do next' }), h('dd', { text: p.next_action || 'Not recorded' }),
        h('dt', { text: 'Plane, live' }), h('dd', null, (p.plane || []).map((id) => h('span', null, planeLink(id), ' ')), h('span', { class: 'view-note', text: ` observed ${p.plane_state_observed_at || 'unknown'}` })),
        p.plane_state_register && p.plane_state && !p.plane_state.includes(p.plane_state_register) ? [h('dt', { text: 'Register said' }), h('dd', { text: `${p.plane_state_register}. Plane has moved since the execution register.` })] : null,
        h('dt', { text: 'Then' }), h('dd', { text: D.roadmap.filter((x) => (x.depends_on || []).includes(p.id)).map((x) => `${x.id} ${x.name}`).join('; ') || 'None recorded' }),
        (p.owner_decisions || []).length ? [h('dt', { text: 'Owner decisions' }), h('dd', { text: p.owner_decisions.join('; ') })] : null),
      compact ? h('p', null, h('button', { class: 'btn', type: 'button', onclick: () => go('roadmap') }, 'Open the roadmap')) : null);
  }

  function viewRoadmap(main) {
    main.append(head('14', 'Foundation roadmap', 'Packages F-01 to F-15 and the deferred F-00 hardening package, with live Plane state and the dependency order from the execution register.',
      `Plane states were read on ${D.plane.observed_at}. An open PR is not merged; a merged source is not runtime proof.`));
    const next = D.roadmap.find((p) => p.readiness === 'in_progress') || D.roadmap.find((p) => p.readiness === 'ready');
    if (next) main.append(nextActionPanel(next));
    const RV = { ready: 'implemented', in_progress: 'partial', blocked: 'missing', deferred: 'unknown', gate: 'decision', done: 'verified', unknown: 'unknown' };
    main.append(graphPanel((P) => {
      const g = G.roadmapGraph(D);
      return [
        ...g.nodes.map((p) => { const v = RV[p.readiness] || 'unknown'; return { group: 'nodes', data: { id: p.id, kind: 'package', label: `${p.id} ${short(p.name, 30)}\n${(p.readiness || 'unknown').replace(/_/g, ' ')}`, shape: 'round-rectangle', color: P[v], wash: P[`${v}-wash`], border: p.readiness === 'deferred' ? 'dashed' : 'solid' } }; }),
        ...g.edges.map((e) => ({ group: 'edges', data: { ...e, kind: 'dep', color: P['rule-2'], line: 'solid', srcArrow: 'none', label: '' } })),
      ];
    }, { name: 'roadmap', short: true, layout: 'dagre', label: 'Roadmap dependency graph' }));
    main.append(h('p', { class: 'view-note', text: 'Readiness colours: in progress amber, blocked red, gate purple, deferred grey with a dashed outline.' }));
    main.append(table([
      { key: 'id', label: 'Package', sort: (p) => p.id, render: (p) => h('span', null, h('b', { text: p.id }), h('span', { class: 'sub', text: p.name })) },
      { key: 'readiness', label: 'Readiness', render: (p) => status(RV[p.readiness] || 'unknown', p.readiness === 'deferred' ? 'deferred' : null).appendChild(document.createTextNode('')) && h('span', null, status(RV[p.readiness] || 'unknown'), h('span', { class: 'sub', text: (p.readiness || 'unknown').replace(/_/g, ' ') })) },
      { key: 'plane', label: 'Plane (live)', nosort: true, render: (p) => h('span', null, (p.plane || []).map((id) => h('span', null, planeLink(id), ' ')), p.plane_state_register ? h('span', { class: 'sub', text: `Register: ${p.plane_state_register}` }) : null) },
      { key: 'depends_on', label: 'Depends on', render: (p) => (p.depends_on || []).join(', ') },
      { key: 'next_action', label: 'Next action', render: (p) => h('span', { class: 'clamp', text: p.next_action || '' }) },
    ], D.roadmap, { onRow: (p) => inspect('roadmap', p.id), selected: (p) => state.sel === p.id }));
  }

  // ------------------------------------------------------------------ inspector
  const inspectorEl = () => document.getElementById('inspector');
  function inspect(kind, id) {
    const el = inspectorEl();
    const body = buildInspector(kind, id);
    if (!body) return;
    state.sel = id; writeHash(true);
    el.replaceChildren(h('header', null, h('div', null, h('div', { class: 'kind', text: body.kind }), h('h2', { text: body.title })),
      h('button', { class: 'btn quiet', type: 'button', onclick: closeInspector, title: 'Close inspector' }, icon('close'), h('span', { class: 'visually-hidden', text: 'Close' }))), ...body.parts);
    el.hidden = false;
    document.querySelector('.shell').classList.add('has-inspector');
    el.scrollTop = 0;
    el.querySelector('h2').setAttribute('tabindex', '-1');
  }
  function closeInspector() {
    inspectorEl().hidden = true;
    document.querySelector('.shell').classList.remove('has-inspector');
    state.sel = null; writeHash(true);
    if (cy) cy.elements().removeClass('faded hl upstream downstream').unselect();
  }
  const sec = (title, ...kids) => (kids.flat().filter(Boolean).length ? h('section', null, h('h3', { text: title }), kids) : null);
  const dl = (pairs) => { const rows = pairs.filter(([, v]) => v !== undefined && v !== null && v !== '' && !(Array.isArray(v) && !v.length)); return rows.length ? h('dl', null, rows.map(([k, v]) => [h('dt', { text: k }), h('dd', null, Array.isArray(v) ? v.join(', ') : typeof v === 'object' && !(v instanceof Node) ? JSON.stringify(v) : v)])) : null; };
  const refList = (kind, ids, labelFn) => (ids && ids.length ? h('ul', { class: 'chiplist' }, ids.map((id) => h('li', null, ref(kind, id, labelFn ? labelFn(id) : id)))) : null);

  function buildInspector(kind, id) {
    if (kind === 'component') {
      const c = comp.get(id); if (!c) return null;
      const det = c.details || {};
      const rels = relsOf.get(id) || [];
      const simple = Object.entries(det).filter(([k, v]) => !['terms', 'fields', 'role_mappings'].includes(k) && (typeof v !== 'object' || Array.isArray(v)));
      return { kind: `${TYPE_LABEL[c.type] || c.type}, ${DOMAIN_LABEL[c.domain] || c.domain}`, title: c.name || c.id, parts: [
        h('p', { class: 'mono view-note', text: c.id }),
        status(c.status?.visual, c.status?.marker || (c.canonical === 'legacy' ? 'legacy' : null)), dims(c.status),
        c.status?.note ? h('p', { class: 'view-note', text: c.status.note }) : null,
        c.summary ? h('p', { text: c.summary }) : null,
        sec('Record', dl([['Classification', c.classification], ['Layer', LAYER_LABEL[c.layer] || c.layer], ['Canonical', c.canonical], ['Owner', c.owner], ['Version', c.version], ['Observed', c.observed_at], ['Authority for', c.authority_for]])),
        sec('Details', dl(simple.map(([k, v]) => [k.replace(/_/g, ' '), Array.isArray(v) ? v.map((x) => (typeof x === 'string' ? x : JSON.stringify(x))) : String(v)]))),
        det.role_mappings ? sec('Role mappings', dl(Object.entries(det.role_mappings))) : null,
        det.fields ? sec(`Fields (${det.fields.length})`, h('button', { class: 'btn', type: 'button', onclick: () => go('acf', { group: c.id }) }, 'Open in the field inspector')) : null,
        det.terms ? sec('Terms', h('p', { class: 'view-note', text: `${det.terms.length} top-level terms.` }), h('button', { class: 'btn', type: 'button', onclick: () => go('taxonomy') }, 'Open the taxonomy view')) : null,
        sec(`Relationships (${rels.length})`, rels.length ? h('ul', null, rels.slice(0, 60).map((r) => h('li', null, ref('relationship', r.id, `${r.source === id ? 'to' : 'from'} ${comp.get(r.source === id ? r.target : r.source)?.name || (r.source === id ? r.target : r.source)}`), ` ${r.type.replace(/_/g, ' ')}, ${r.mechanism.replace(/_/g, ' ')}`))) : null),
        sec('Gaps', refList('gap', (gapsOf.get(id) || []).map((g) => g.id), (gid) => `${gid} ${gapById.get(gid).action}`)),
        sec('Requirements', refList('requirement', (reqsOf.get(id) || []).map((r) => r.id))),
        sec('Legacy register', refList('legacy', (legOf.get(id) || []).map((l) => l.id))),
        sec('Plane', planeList(c.plane)),
        sec('Evidence', evidence(c.evidence)),
      ] };
    }
    if (kind === 'relationship') {
      const r = relById.get(id); if (!r) return null;
      return { kind: 'Relationship', title: `${comp.get(r.source)?.name || r.source} ${r.type.replace(/_/g, ' ')} ${comp.get(r.target)?.name || r.target}`, parts: [
        h('p', { class: 'mono view-note', text: r.id }), status(r.status?.visual, r.status?.marker), dims(r.status),
        sec('Record', dl([['From', ref('component', r.source)], ['To', ref('component', r.target)], ['Label', r.label], ['Mechanism', r.mechanism], ['Direction', r.direction], ['Cardinality', r.cardinality], ['Authority', r.authority], ['Editable', r.editable], ['Consumer', r.consumer], ['Note', r.note || r.status?.note]])),
        sec('Evidence', evidence(r.evidence)),
      ] };
    }
    if (kind === 'gap') {
      const g = gapById.get(id); if (!g) return null;
      return { kind: `Gap, ${g.action}`, title: g.title, parts: [
        h('p', { class: 'mono view-note', text: g.id }),
        dl([['Action', `${g.action}: ${ACTION_HINT[g.action]}`], ['Severity', g.severity || 'unrated'], ['Domain', DOMAIN_LABEL[g.domain]], ['Package', g.package], ['Source', g.source_ref], ['Owner action', g.owner_action]]),
        g.description ? h('p', { text: g.description }) : null,
        g.native_insufficiency ? sec('Why native tools are insufficient', h('p', { text: g.native_insufficiency })) : null,
        sec('Components', refList('component', g.components, (c) => comp.get(c)?.name || c)),
        sec('Requirements', refList('requirement', (g.requirements || []).filter((r) => reqById.has(r)))),
        sec('Plane', planeList(g.plane)), sec('Evidence', evidence(g.evidence)),
      ] };
    }
    if (kind === 'requirement') {
      const r = reqById.get(id); if (!r) return null;
      return { kind: `Requirement, ${DOMAIN_LABEL[r.domain]}`, title: r.title, parts: [
        h('p', { class: 'mono view-note', text: r.id }),
        dl([['Confirmation', r.confirmation.replace(/_/g, ' ')], ['Coverage', r.coverage.replace(/_/g, ' ')], ['Register domain', r.register_domain], ['Reconciliation', r.reconciliation_class], ['Provider', r.provider]]),
        r.statement ? sec('Statement', h('p', { text: r.statement })) : null,
        r.implementation ? sec('Implementation', h('p', { text: r.implementation })) : null,
        r.gap ? sec('Remaining gap', h('p', { text: r.gap })) : null,
        sec('Supported by', refList('component', r.supports, (c) => comp.get(c)?.name || c)),
        sec('Plane', planeList(r.plane)), sec('Evidence', evidence(r.evidence)),
      ] };
    }
    if (kind === 'legacy') {
      const l = legById.get(id); if (!l) return null;
      return { kind: `Legacy, ${l.disposition}`, title: l.legacy_item, parts: [
        h('p', { class: 'mono view-note', text: `${l.id} (${l.register_ref || ''})` }),
        dl([['Disposition', l.disposition], ['Stage', (l.lifecycle_stage || '').replace(/_/g, ' ')], ['Replacement', l.canonical_replacement], ['Consumers', l.consumers], ['Mapping dependencies', l.source_mapping_dependencies], ['Overlap', l.overlap], ['Migration', l.migration_requirements], ['Blockers', l.blockers]]),
        sec('Legacy components', refList('component', l.legacy_components, (c) => comp.get(c)?.name || c)),
        sec('Replacement components', refList('component', l.replacement_components, (c) => comp.get(c)?.name || c)),
        sec('Plane', planeList(l.plane)), sec('Evidence', evidence(l.evidence)),
      ] };
    }
    if (kind === 'roadmap') {
      const p = pkgById.get(id); if (!p) return null;
      return { kind: 'Roadmap package', title: `${p.id} ${p.name}`, parts: [
        dl([['Readiness', p.readiness], ['Priority', p.priority], ['Plane (live)', p.plane_state], ['Register state', p.plane_state_register], ['Depends on', p.depends_on], ['Blocked by', p.blocked_by_plane], ['Scope', p.scope], ['Existing', p.existing_implementation], ['Next action', p.next_action], ['Owner decisions', p.owner_decisions]]),
        (p.slices || []).length ? sec('Slices', h('ul', null, p.slices.map((s) => h('li', null, h('b', { text: s.id }), ` ${s.title}: ${s.state || ''}. ${s.note || ''}`)))) : null,
        sec('Plane', planeList(p.plane)), sec('Evidence', evidence(p.evidence)),
      ] };
    }
    if (kind === 'journey') {
      const j = jById.get(id); if (!j) return null;
      return { kind: 'Journey', title: j.name, parts: [j.summary ? h('p', { text: j.summary }) : null,
        sec('Hand-offs', h('ul', null, j.transitions.map((t) => h('li', null, `${t.from} to ${t.to}: ${EVID_LABEL[t.verified] || t.verified}${t.note ? '. ' + t.note : ''}`)))),
        sec('Evidence', evidence(j.evidence))] };
    }
    if (kind === 'step') {
      const [jid, sid] = id.split('::'); const j = jById.get(jid); const s = j?.steps.find((x) => x.id === sid); if (!s) return null;
      return { kind: `Journey step, ${j.name}`, title: s.label, parts: [status(s.status), s.note ? h('p', { text: s.note }) : null,
        sec('Components', refList('component', s.components, (c) => comp.get(c)?.name || c)), sec('Evidence', evidence(s.evidence || j.evidence))] };
    }
    if (kind === 'transition') {
      const [lid, i] = id.split('::'); const l = lcById.get(lid); const t = l?.transitions[Number(i)]; if (!t) return null;
      return { kind: `Transition, ${l.name}`, title: `${t.from} to ${t.to}`, parts: [
        dl([['Evidence', t.status.replace(/_/g, ' ')], ['Trigger', t.trigger], ['Actor', t.actor], ['Preconditions', t.preconditions], ['Authorisation', t.authorization], ['Guards', t.guards], ['Side effects', t.side_effects], ['Effective time', t.effective_time], ['Idempotency', t.idempotency], ['Retry', t.retry], ['Failure', t.failure], ['Recovery', t.recovery], ['Audit', t.audit]]),
        sec('Lifecycle evidence', evidence(l.evidence))] };
    }
    return null;
  }

  // ------------------------------------------------------------------ search
  const SEARCH = [];
  function indexSearch() {
    const add = (kind, id, label, hay, exact) => SEARCH.push({ kind, id, label, hay: hay.toLowerCase(), exact: exact.map((x) => String(x).toLowerCase()) });
    for (const c of D.components) {
      add('component', c.id, c.name || c.id, `${c.id} ${c.name} ${c.summary || ''} ${c.details?.slug || ''} ${c.details?.key || ''}`, [c.id, c.name, c.details?.slug, c.details?.key, c.id.split(':')[1]].filter(Boolean));
      for (const f of c.details?.fields || []) add('field', `${c.id}::${f.name}`, `${f.name} in ${c.name}`, `${f.name} ${f.key} ${f.label}`, [f.name, f.key]);
    }
    for (const r of D.requirements) add('requirement', r.id, r.title, `${r.id} ${r.title} ${r.statement || ''}`, [r.id]);
    for (const g of D.gaps) add('gap', g.id, g.title, `${g.id} ${g.action} ${g.title} ${g.description || ''}`, [g.id]);
    for (const l of D.legacy) add('legacy', l.id, l.legacy_item, `${l.id} ${l.legacy_item} ${l.canonical_replacement || ''}`, [l.id, l.legacy_item]);
    for (const l of D.lifecycles) add('lifecycle', l.id, l.name, `${l.id} ${l.name}`, [l.id]);
    for (const j of D.journeys) add('journey', j.id, j.name, `${j.id} ${j.name}`, [j.id]);
    for (const p of D.roadmap) add('roadmap', p.id, p.name, `${p.id} ${p.name} ${(p.plane || []).join(' ')}`, [p.id, ...(p.plane || [])]);
    for (const r of D.relationships) add('relationship', r.id, r.label || r.id, r.id, [r.id]);
  }
  function searchFor(q) {
    q = q.trim().toLowerCase(); if (!q) return [];
    const exact = SEARCH.filter((s) => s.exact.includes(q));
    const words = q.split(/\s+/);
    const rest = SEARCH.filter((s) => !exact.includes(s) && words.every((w) => s.hay.includes(w)));
    const kindRank = { component: 0, field: 1, gap: 2, requirement: 3, roadmap: 4, legacy: 5, lifecycle: 6, journey: 7, relationship: 8 };
    rest.sort((a, b) => kindRank[a.kind] - kindRank[b.kind] || a.label.localeCompare(b.label));
    return [...exact, ...rest].slice(0, 40);
  }
  function openResult(s) {
    if (s.kind === 'field') { const [gid, fname] = s.id.split('::'); go('acf', { group: gid, field: fname }); inspect('component', gid); setTimeout(() => document.getElementById('field-inspector')?.scrollIntoView({ block: 'start' }), 50); return; }
    if (s.kind === 'component') {
      const c = comp.get(s.id);
      const v = ['plugin', 'custom_plugin', 'mu_plugin', 'theme', 'wp_core', 'external', 'operation'].includes(c.type) ? 'plugins'
        : c.type === 'cpt' ? 'cpt' : c.type === 'taxonomy' ? 'taxonomy' : ['acf_group', 'options_page'].includes(c.type) ? 'acf'
          : ['code_module', 'snippet'].includes(c.type) ? 'code' : c.type === 'identity' || c.type === 'actor' ? 'identity' : ['entity', 'storage'].includes(c.type) ? 'erd' : state.view;
      state.view = v; state.params = c.type === 'acf_group' || c.type === 'options_page' ? { group: c.id } : {}; state.f = G.isInternal(c) ? { internal: true } : {}; state.sel = s.id; writeHash(); render(); inspect('component', s.id); return;
    }
    const map = { gap: 'gaps', requirement: 'requirements', legacy: 'legacy', roadmap: 'roadmap', journey: 'journeys', relationship: state.view };
    if (s.kind === 'lifecycle') { go('lifecycles', { lc: s.id }); return; }
    state.view = map[s.kind]; state.params = {}; state.f = {}; state.sel = s.id; writeHash(); render();
    inspect(s.kind === 'journey' ? 'journey' : s.kind, s.id);
  }
  function wireSearch() {
    const input = document.getElementById('search');
    const list = document.getElementById('search-results');
    let results = []; let active = -1;
    const draw = () => {
      list.replaceChildren(...results.map((s, i) => h('li', { role: 'presentation' }, h('button', { type: 'button', role: 'option', id: `sr-${i}`, 'aria-selected': i === active ? 'true' : 'false', onclick: () => { close(); openResult(s); } },
        h('span', { class: 'kind', text: s.kind }), h('span', null, s.label, h('span', { class: 'hit-id', text: s.id.replace('::', ' field ') }))))));
      list.hidden = !results.length;
      input.setAttribute('aria-expanded', String(!!results.length));
      if (active >= 0) input.setAttribute('aria-activedescendant', `sr-${active}`); else input.removeAttribute('aria-activedescendant');
      if (input.value.trim() && !results.length) { list.replaceChildren(h('li', { class: 'view-note', style: 'padding:8px', text: 'No match. Try an exact key such as content_topic, VGN-57 or primary_author.' })); list.hidden = false; }
    };
    const close = () => { results = []; active = -1; list.hidden = true; input.setAttribute('aria-expanded', 'false'); };
    input.addEventListener('input', () => { results = searchFor(input.value); active = results.length ? 0 : -1; draw(); });
    input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') { active = Math.min(active + 1, results.length - 1); draw(); e.preventDefault(); }
      else if (e.key === 'ArrowUp') { active = Math.max(active - 1, 0); draw(); e.preventDefault(); }
      else if (e.key === 'Enter' && results[active]) { const s = results[active]; close(); openResult(s); }
      else if (e.key === 'Escape') { close(); }
    });
    document.addEventListener('click', (e) => { if (!e.target.closest('.search')) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'SELECT') { e.preventDefault(); input.focus(); } });
  }

  // ------------------------------------------------------------------ shell
  function drawSidebar() {
    const nav = document.getElementById('nav');
    const groups = uniq(VIEWS.map((v) => v.group));
    nav.replaceChildren(...groups.map((g) => [h('h2', { text: g }), h('ol', null, VIEWS.filter((v) => v.group === g).map((v) => h('li', null,
      h('a', { href: `#${v.id}`, 'aria-current': state.view === v.id ? 'page' : null, onclick: (e) => { e.preventDefault(); document.querySelector('.sidebar').classList.remove('open'); go(v.id); } }, h('span', { class: 'n', text: v.n }), v.title))))]).flat(),
    h('div', { class: 'meta' },
      h('p', null, 'Built ', h('span', { class: 'num', text: D.meta.generated_at.slice(0, 10) })),
      h('p', null, 'Baseline ', h('code', { text: String(D.meta.baseline_commit).slice(0, 10) })),
      h('p', null, 'Plane observed ', h('span', { class: 'num', text: D.plane.observed_at })),
      h('p', null, h('a', { href: 'README.md' }, 'How to read and rebuild'))));
  }
  function render() {
    const main = document.getElementById('main');
    const v = VIEWS.find((x) => x.id === state.view) || VIEWS[0];
    document.title = `${v.title}: VG Nova architecture explorer`;
    drawSidebar();
    if (cy) { cy.destroy(); cy = null; }
    main.replaceChildren();
    try { v.render(main); }
    catch (err) { main.replaceChildren(h('div', { class: 'state error' }, h('h2', { text: 'This view failed to render' }), h('p', { text: String(err && err.message || err) }), h('p', { text: 'Rebuild the data with npm run build, then reload. Other views may still work.' }))); console.error(err); }
    main.focus({ preventScroll: true });
    window.scrollTo(0, 0);
    if (state.sel) { const kind = guessKind(state.sel); if (kind) inspect(kind, state.sel); } else if (!inspectorEl().hidden) closeInspector();
  }
  function guessKind(id) {
    if (comp.has(id)) return 'component';
    if (relById.has(id)) return 'relationship';
    if (gapById.has(id)) return 'gap';
    if (reqById.has(id)) return 'requirement';
    if (legById.has(id)) return 'legacy';
    if (pkgById.has(id)) return 'roadmap';
    if (jById.has(id)) return 'journey';
    if (id.includes('::')) { const [a] = id.split('::'); if (jById.has(a)) return 'step'; if (lcById.has(a)) return 'transition'; }
    return null;
  }
  function wireTheme() {
    const btn = document.getElementById('theme');
    let saved = null; try { saved = localStorage.getItem('vgn-theme'); } catch { /* storage may be blocked */ }
    if (saved) document.documentElement.setAttribute('data-theme', saved);
    const label = () => { const cur = document.documentElement.getAttribute('data-theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); btn.querySelector('.t').textContent = cur === 'dark' ? 'Light mode' : 'Dark mode'; return cur; };
    label();
    btn.addEventListener('click', () => {
      const next = label() === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('vgn-theme', next); } catch { /* ignore */ }
      label(); render();
    });
  }

  function boot() {
    if (!D || !G) {
      document.getElementById('main').replaceChildren(h('div', { class: 'state error' }, h('h2', { text: 'The dataset did not load' }),
        h('p', { text: 'data/bundle.js or scripts/graph-model.js is missing. From docs/visualisation/vgnova run npm ci and npm run build, then reload this page.' })));
      return;
    }
    // vendor/cytoscape-dagre registers itself when the cytoscape global exists.
    indexSearch(); wireSearch(); wireTheme();
    document.getElementById('menu').addEventListener('click', () => document.querySelector('.sidebar').classList.toggle('open'));
    document.getElementById('print').addEventListener('click', () => window.print());
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !inspectorEl().hidden && document.activeElement.id !== 'search') closeInspector(); });
    window.addEventListener('popstate', () => { readHash(); render(); });
    readHash(); render();
  }
  window.VGNExplorer = { views: VIEWS.map((v) => v.id), go, inspect, searchFor };
  boot();
})();
