#!/usr/bin/env node
// Writes static SVG diagrams to diagrams/ from architecture-data.json.
// Uses the same graph model as the page (scripts/graph-model.js) and the vendored dagre layout,
// so the files match what the explorer shows with no filters set.
// Run after build-data.mjs: npm run diagrams
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';
import './graph-model.js';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const data = JSON.parse(readFileSync(join(root, 'architecture-data.json'), 'utf8'));
const G = globalThis.VGNGraph;

// Load the vendored UMD dagre build without a bundler.
const sandbox = { module: { exports: {} } };
sandbox.exports = sandbox.module.exports; sandbox.window = sandbox; sandbox.self = sandbox;
vm.runInNewContext(readFileSync(join(root, 'vendor', 'dagre-0.8.5.min.js'), 'utf8'), sandbox);
const dagre = sandbox.module.exports.graphlib ? sandbox.module.exports : sandbox.dagre;

// Light-mode values of the status tokens in styles/tokens.css, resolved to sRGB.
const P = {
  verified: '#137738', 'verified-wash': '#dff6e2', implemented: '#1c65c8', 'implemented-wash': '#e2f0ff',
  partial: '#9f5d00', 'partial-wash': '#ffeecf', missing: '#be2323', 'missing-wash': '#ffe9e5',
  decision: '#7a41af', 'decision-wash': '#f5ecff', unknown: '#6d7279', 'unknown-wash': '#e9ebef',
  paper: '#f8fbfe', ink: '#111825', 'ink-2': '#363e49', muted: '#5d646e', 'rule-2': '#c2c8cf', accent: '#0462d3', 'accent-wash': '#e3f0ff',
};
const VISUAL = { verified: 'Verified', implemented: 'Implemented, not verified', partial: 'Partial', missing: 'Missing', decision: 'Decision needed', unknown: 'Unknown' };
const TYPE_LABEL = { actor: 'Actor', wp_core: 'WordPress core', plugin: 'Plugin', custom_plugin: 'Custom plugin', mu_plugin: 'MU plugin', snippet: 'Snippet', theme: 'Theme', code_module: 'Code module', external: 'External service', cpt: 'Post type', taxonomy: 'Taxonomy', acf_group: 'ACF field group', options_page: 'ACF options page', bricks_template: 'Bricks template', entity: 'Entity', identity: 'Identity', storage: 'Storage', operation: 'Operation' };
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const short = (s, n = 34) => (s && s.length > n ? s.slice(0, n - 1) + '…' : s || '');

function layout(nodes, edges, rankdir = 'LR') {
  const g = new dagre.graphlib.Graph({ multigraph: true });
  g.setGraph({ rankdir, nodesep: 16, ranksep: 80, edgesep: 8, marginx: 24, marginy: 24 });
  g.setDefaultEdgeLabel(() => ({}));
  for (const n of nodes) {
    const w = Math.max(...n.lines.map((l, i) => l.length * (i ? 5.6 : 6.6))) + 24;
    g.setNode(n.id, { ...n, width: Math.min(Math.max(w, 70), 240), height: 18 + n.lines.length * 14 });
  }
  for (const e of edges) if (g.hasNode(e.source) && g.hasNode(e.target)) g.setEdge(e.source, e.target, { ...e }, e.id);
  dagre.layout(g);
  return g;
}

function svg(g, title, caption) {
  const gr = g.graph();
  // Never narrower than the title, caption and legend.
  const W = Math.max(Math.ceil(gr.width), 980); const legendH = 56; const H = Math.ceil(gr.height) + legendH;
  const out = [`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}" width="${W}" height="${H}" font-family="system-ui, -apple-system, 'Segoe UI', sans-serif">`,
    `<title>${esc(title)}</title>`, `<desc>${esc(caption)}</desc>`,
    `<rect width="100%" height="100%" fill="${P.paper}"/>`,
    '<defs><marker id="a" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0 0L10 5L0 10z" fill="context-stroke"/></marker></defs>',
    `<text x="24" y="22" font-size="14" font-weight="600" fill="${P.ink}">${esc(title)}</text>`,
    `<text x="24" y="40" font-size="10" fill="${P.muted}">${esc(caption)}</text>`];
  let lx = 24;
  for (const [v, label] of Object.entries(VISUAL)) {
    out.push(`<rect x="${lx}" y="${H - 22}" width="12" height="12" rx="3" fill="${P[v + '-wash']}" stroke="${P[v]}" stroke-width="2"/><text x="${lx + 17}" y="${H - 12}" font-size="10" fill="${P['ink-2']}">${esc(label)}</text>`);
    lx += 30 + label.length * 5.6;
  }
  out.push(`<rect x="${lx}" y="${H - 22}" width="12" height="12" rx="3" fill="none" stroke="${P.muted}" stroke-width="2" stroke-dasharray="3 2"/><text x="${lx + 17}" y="${H - 12}" font-size="10" fill="${P['ink-2']}">Dashed: legacy, proposed or deferred</text>`);
  out.push(`<g transform="translate(0 ${legendH - 8})">`);
  for (const id of g.edges()) {
    const e = g.edge(id);
    const pts = e.points.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ');
    out.push(`<polyline points="${pts}" fill="none" stroke="${e.color}" stroke-width="1.3"${e.dashed ? ' stroke-dasharray="5 4"' : ''} marker-end="url(#a)"${e.both ? ' marker-start="url(#a)"' : ''}><title>${esc(e.title || id.name || '')}</title></polyline>`);
  }
  for (const id of g.nodes()) {
    const n = g.node(id);
    const x = n.x - n.width / 2; const y = n.y - n.height / 2;
    out.push(`<g><title>${esc(n.id)}</title><rect x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${n.width.toFixed(1)}" height="${n.height}" rx="6" fill="${n.wash}" stroke="${n.color}" stroke-width="2"${n.dashed ? ' stroke-dasharray="6 4"' : ''}/>`);
    n.lines.forEach((ln, i) => out.push(`<text x="${n.x.toFixed(1)}" y="${(y + 16 + i * 14).toFixed(1)}" font-size="${i ? 9.5 : 11}" text-anchor="middle" fill="${i ? P.muted : P.ink}">${esc(ln)}</text>`));
    out.push('</g>');
  }
  out.push('</g></svg>');
  return out.join('\n') + '\n';
}

const stamp = `Data built ${data.meta.generated_at.slice(0, 10)} from baseline ${String(data.meta.baseline_commit).slice(0, 10)}; Plane observed ${data.meta.plane_observed_at}. Derived view, not an authority.`;
const outDir = join(root, 'diagrams'); mkdirSync(outDir, { recursive: true });
const written = [];
const write = (file, body) => { writeFileSync(join(outDir, file), body); written.push(file); };

const compNode = (c) => {
  const v = c.status?.visual || 'unknown';
  return { id: c.id, lines: [short(c.name || c.id), TYPE_LABEL[c.type] || c.type], color: P[v], wash: P[`${v}-wash`], dashed: !!c.status?.marker || c.canonical === 'legacy' };
};
const relEdge = (r) => {
  const v = r.status?.visual || 'unknown';
  return { id: r.id, source: r.source, target: r.target, color: P[v], dashed: ['logical', 'unknown'].includes(r.mechanism) || !!r.status?.marker, both: r.direction === 'bidirectional', title: `${r.id} (${r.mechanism}${r.cardinality ? ', ' + r.cardinality : ''})` };
};

const TITLES = { plugins: 'Plugin ecosystem and ownership', cpt: 'Post types, taxonomies, field groups and templates', erd: 'Entity relationships (storage mechanisms, no SQL foreign keys)', identity: 'Identity and Mense', code: 'Custom code' };
for (const view of Object.keys(TITLES)) {
  const g = G.build(view, data, {});
  write(`${view}.svg`, svg(layout(g.nodes.map(compNode), g.edges.map(relEdge), view === 'identity' ? 'TB' : 'LR'), `VG Nova: ${TITLES[view]}`, `${g.nodes.length} nodes, ${g.edges.length} edges. ${stamp}`));
}

const DOMAIN_LABEL = { presentation: 'Presentation', content: 'Content', identity: 'Identity and Mense', commerce: 'Commerce', memberships: 'Memberships', learning: 'Learning', events: 'Events', media: 'Media', crm: 'CRM', operations: 'Operations', platform: 'Platform' };
{
  const pairs = G.domainGraph(data);
  const nodes = Object.keys(DOMAIN_LABEL).map((d) => ({ id: d, lines: [DOMAIN_LABEL[d], `${data.components.filter((c) => c.domain === d).length} components`], color: P.accent, wash: P['accent-wash'] }));
  const edges = pairs.map((p) => ({ id: `${p.a}-${p.b}`, source: p.a, target: p.b, color: P['rule-2'], both: true, title: `${p.n} relationships` }));
  write('overview-domains.svg', svg(layout(nodes, edges, 'LR'), 'VG Nova: how the domains connect', `Edges join domains that share at least one recorded relationship; hover an edge for the count. ${stamp}`));
}

const RV = { ready: 'implemented', in_progress: 'partial', blocked: 'missing', deferred: 'unknown', gate: 'decision', done: 'verified', unknown: 'unknown' };
{
  const g = G.roadmapGraph(data);
  const nodes = g.nodes.map((p) => { const v = RV[p.readiness] || 'unknown'; return { id: p.id, lines: [`${p.id} ${short(p.name, 30)}`, `${(p.readiness || 'unknown').replace(/_/g, ' ')}; ${short(p.plane_state || '', 34)}`], color: P[v], wash: P[`${v}-wash`], dashed: p.readiness === 'deferred' }; });
  write('roadmap.svg', svg(layout(nodes, g.edges.map((e) => ({ ...e, color: P['rule-2'] })), 'LR'), 'VG Nova: foundation roadmap dependencies', `Readiness colours: in progress amber, blocked red, gate purple, deferred grey dashed. ${stamp}`));
}

const TV = { verified: 'verified', implemented_unverified: 'implemented', unverified: 'unknown', unresolved_policy: 'decision', proposed: 'unknown' };
for (const lc of data.lifecycles.filter((l) => l.transitions.length >= 4)) {
  const nodes = lc.states.map((s) => ({ id: s.id, lines: [short(s.label, 30), s.terminal ? 'terminal' : (s.kind || '').replace(/_/g, ' ')], color: s.terminal ? P['ink-2'] : P.accent, wash: s.terminal ? P['unknown-wash'] : P['accent-wash'], dashed: s.kind === 'proposed' }));
  const edges = lc.transitions.map((t, i) => ({ id: `t${i}`, source: t.from, target: t.to, color: P[TV[t.status] || 'unknown'], dashed: ['unverified', 'proposed', 'unresolved_policy'].includes(t.status), title: `${t.from} to ${t.to}: ${t.status.replace(/_/g, ' ')}${t.trigger ? '. ' + t.trigger : ''}` }));
  write(`lifecycle-${lc.id}.svg`, svg(layout(nodes, edges, 'LR'), `VG Nova lifecycle ${lc.id}: ${lc.name}`, `${lc.states.length} states, ${lc.transitions.length} transitions. Edge colour is transition evidence. ${stamp}`));
}

console.log(`wrote ${written.length} diagrams: ${written.join(', ')}`);
