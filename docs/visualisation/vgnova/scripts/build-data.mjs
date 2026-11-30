#!/usr/bin/env node
// Build and validate the VG Nova Architecture Explorer dataset.
//
// Inputs:  data/fragments/*.json   (one fragment per extraction slice)
//          data/plane-live.json    (dated read-only Plane snapshot)
//          architecture-data.schema.json
// Outputs: architecture-data.json, evidence-register.json, gap-register.json,
//          roadmap-data.json, data/bundle.js (offline loader), data/validation-report.json
//
// The explorer is a derived, dated view. Fix data in the fragments (or in
// fragments/zz-parent-corrections.json), never in the generated outputs.

import { readFileSync, writeFileSync, readdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, '..');
const repoRoot = resolve(root, '..', '..', '..');
const fragDir = join(root, 'data', 'fragments');
const ARRAYS = ['components', 'relationships', 'requirements', 'gaps', 'lifecycles', 'journeys', 'legacy', 'roadmap'];

const readJson = (p) => JSON.parse(readFileSync(p, 'utf8'));
const git = (...args) => {
  try { return execFileSync('git', ['-C', repoRoot, ...args], { encoding: 'utf8' }).trim(); } catch { return null; }
};

// ---------------------------------------------------------------- merge
const report = { errors: [], warnings: [], duplicates: [], aliasesApplied: 0, fragments: [] };
const merged = Object.fromEntries(ARRAYS.map((k) => [k, []]));
const index = Object.fromEntries(ARRAYS.map((k) => [k, new Map()]));
const aliases = {};
const drop = new Set();
const overrides = [];

const fragmentFiles = readdirSync(fragDir).filter((f) => f.endsWith('.json')).sort();
const fragments = fragmentFiles.map((f) => ({ file: f, data: readJson(join(fragDir, f)) }));

// Parent corrections carry aliases, drops and field overrides; collect them first.
for (const { data } of fragments) {
  Object.assign(aliases, data.aliases || {});
  for (const id of data.drop || []) drop.add(id);
  overrides.push(...(data.overrides || []));
}

const alias = (id) => {
  if (typeof id !== 'string') return id;
  if (aliases[id]) { report.aliasesApplied += 1; return aliases[id]; }
  return id;
};

// Rewrite every ID-bearing field through the alias table.
function normalise(kind, item) {
  const mapList = (xs) => (Array.isArray(xs) ? [...new Set(xs.map(alias))] : xs);
  if (kind === 'components') {
    item.id = alias(item.id);
    item.dependencies = mapList(item.dependencies);
    if (item.details) {
      for (const key of ['taxonomies', 'acf_groups', 'relationship_dependencies', 'attached_to', 'applies_to', 'related_adapters', 'native_dependency']) {
        if (Array.isArray(item.details[key])) item.details[key] = mapList(item.details[key]);
      }
      if (Array.isArray(item.details.fields)) {
        for (const f of item.details.fields) if (Array.isArray(f.targets)) f.targets = mapList(f.targets);
      }
    }
  }
  if (kind === 'relationships') { item.source = alias(item.source); item.target = alias(item.target); }
  if (kind === 'requirements') item.supports = mapList(item.supports);
  if (kind === 'gaps') item.components = mapList(item.components);
  if (kind === 'journeys') for (const s of item.steps || []) s.components = mapList(s.components);
  if (kind === 'legacy') { item.legacy_components = mapList(item.legacy_components); item.replacement_components = mapList(item.replacement_components); }
  return item;
}

for (const { file, data } of fragments) {
  const counts = {};
  for (const kind of ARRAYS) {
    const list = data[kind] || [];
    counts[kind] = list.length;
    for (const raw of list) {
      const item = normalise(kind, structuredClone(raw));
      if (drop.has(`${kind}:${item.id}`) || drop.has(item.id)) continue;
      item._fragment = file.replace(/\.json$/, '');
      const prior = index[kind].get(item.id);
      if (prior) {
        // The same ID must describe the same thing. Different records sharing an ID would silently lose one.
        const same = kind === 'relationships'
          ? prior.source === item.source && prior.target === item.target
          : (prior.title ?? prior.name) === (item.title ?? item.name);
        if (!same) report.errors.push(`${kind} ${item.id} is defined differently in ${prior._fragment} and ${item._fragment}`);
        // First definition wins; merge evidence and record the duplicate for review.
        const seen = new Set(prior.evidence.map((e) => JSON.stringify(e)));
        for (const e of item.evidence || []) if (!seen.has(JSON.stringify(e))) prior.evidence.push(e);
        report.duplicates.push({ kind, id: item.id, kept: prior._fragment, dropped: item._fragment });
        continue;
      }
      index[kind].set(item.id, item);
      merged[kind].push(item);
    }
  }
  report.fragments.push({ file, fragment: data.fragment, counts, agent_notes: data.agent_notes || [], sources_read: data.sources_read || [] });
}

// Field overrides from parent review: { kind, id, set: { path: value } }
for (const o of overrides) {
  const item = index[o.kind]?.get(o.id);
  if (!item) { report.errors.push(`override target missing: ${o.kind} ${o.id}`); continue; }
  for (const [path, value] of Object.entries(o.set)) {
    const keys = path.split('.');
    let t = item;
    while (keys.length > 1) { const k = keys.shift(); t[k] ??= {}; t = t[k]; }
    t[keys[0]] = value;
  }
  if (o.evidence) item.evidence.push(...o.evidence);
}

// ---------------------------------------------------------------- Plane overlay
const plane = readJson(join(root, 'data', 'plane-live.json'));
const planeById = new Map(plane.items.map((p) => [p.id, p]));
for (const pkg of merged.roadmap) {
  pkg.plane_state_register = pkg.plane_state ?? null;
  const live = pkg.plane.map((id) => planeById.get(id)).filter(Boolean);
  if (live.length) {
    pkg.plane_state = live.map((p) => `${p.id}: ${p.state}`).join('; ');
    pkg.plane_state_observed_at = plane.observed_at;
  }
}

// ---------------------------------------------------------------- derived ownership edges
// Registration owner and module containment are recorded as text on components.
// Turn them into explicit "owns" edges so internal types are not detached nodes.
// The edge inherits the component's evidence; it adds no new fact.
const OWNER_TO_ID = {
  'WordPress core': 'wp:core',
  'Tickera/plugin family': 'plugin:tickera',
  'Tickera': 'plugin:tickera',
  'Masteriyo': 'plugin:learning-management-system',
  'FluentCRM': 'plugin:fluent-crm',
  'ACF Pro internal': 'plugin:advanced-custom-fields-pro',
  'ACF Pro (json label; see source note)': 'plugin:advanced-custom-fields-pro',
  'ACF Pro (db label; see source note)': 'plugin:advanced-custom-fields-pro',
  'WooCommerce': 'plugin:woocommerce',
  'Novamira': 'plugin:novamira',
  'Voelgoed Member Perks': 'plugin:voelgoed-member-perks',
  'Bricks': 'theme:bricks',
  'Paid Memberships Pro': 'plugin:paid-memberships-pro',
  'HappyFiles': 'plugin:happyfiles-pro',
  'Voelgoed Platform Core': 'plugin:voelgoed-platform-core',
};
const MODULE_PARENT = [
  [/^code:platform-core-/, 'plugin:voelgoed-platform-core'],
  [/^code:member-perks-/, 'plugin:voelgoed-member-perks'],
];
const relIds = new Set(merged.relationships.map((r) => r.id));
const hasEdge = new Set(merged.relationships.map((r) => `${r.source}|${r.target}`));
report.derivedEdges = 0;
for (const c of [...merged.components]) {
  let owner = null;
  if (c.type === 'cpt' || c.type === 'taxonomy') owner = OWNER_TO_ID[c.details?.registration_owner] || null;
  for (const [re, parent] of MODULE_PARENT) if (re.test(c.id)) owner = parent;
  if (!owner || owner === c.id || !index.components.has(owner)) continue;
  if (hasEdge.has(`${owner}|${c.id}`) || hasEdge.has(`${c.id}|${owner}`)) continue;
  const id = `rel:${owner.split(':')[1]}--owns--${c.id.split(':')[1]}`;
  if (relIds.has(id)) continue;
  const edge = {
    id, source: owner, target: c.id, type: 'owns',
    mechanism: c.type === 'code_module' ? 'code_dependency' : 'plugin_dependency',
    status: { ...c.status, note: 'Derived from the recorded registration owner or module location.' },
    views: c.type === 'code_module' ? ['code', 'plugins'] : ['cpt', 'plugins'],
    note: 'Derived by build-data.mjs from the component record.',
    evidence: c.evidence.slice(0, 2),
    _fragment: 'derived',
  };
  merged.relationships.push(edge);
  index.relationships.set(id, edge);
  relIds.add(id);
  report.derivedEdges += 1;
}

// ---------------------------------------------------------------- validation
const componentIds = new Set(merged.components.map((c) => c.id));
const requirementIds = new Set(merged.requirements.map((r) => r.id));
const checkRef = (where, id) => { if (id && !componentIds.has(id)) report.errors.push(`${where} -> unknown component ${id}`); };

for (const r of merged.relationships) { checkRef(`relationship ${r.id} source`, r.source); checkRef(`relationship ${r.id} target`, r.target); }
for (const c of merged.components) for (const d of c.dependencies || []) checkRef(`component ${c.id} dependency`, d);
for (const g of merged.gaps) for (const id of g.components || []) checkRef(`gap ${g.id}`, id);
for (const r of merged.requirements) for (const id of r.supports || []) checkRef(`requirement ${r.id} supports`, id);
for (const j of merged.journeys) {
  const steps = new Set(j.steps.map((s) => s.id));
  for (const s of j.steps) for (const id of s.components || []) checkRef(`journey ${j.id} step ${s.id}`, id);
  for (const t of j.transitions) if (!steps.has(t.from) || !steps.has(t.to)) report.errors.push(`journey ${j.id} transition ${t.from}->${t.to} uses unknown step`);
}
for (const l of merged.lifecycles) {
  const states = new Set(l.states.map((s) => s.id));
  for (const t of l.transitions) if (!states.has(t.from) || !states.has(t.to)) report.errors.push(`lifecycle ${l.id} transition ${t.from}->${t.to} uses unknown state`);
}
for (const l of merged.legacy) for (const id of [...(l.legacy_components || []), ...(l.replacement_components || [])]) checkRef(`legacy ${l.id}`, id);
for (const g of merged.gaps) {
  if (g.action === 'CREATE' && !g.native_insufficiency) report.errors.push(`gap ${g.id} is CREATE without native_insufficiency`);
  for (const r of g.requirements || []) if (!requirementIds.has(r)) report.warnings.push(`gap ${g.id} cites requirement ${r} not present in requirements`);
}

// Orphans: components that nothing references. Unconnected inventory nodes that
// a gap, requirement, journey or legacy entry cites are reported as standalone.
const referenced = new Set();
for (const r of merged.relationships) { referenced.add(r.source); referenced.add(r.target); }
const cited = new Set();
for (const g of merged.gaps) for (const id of g.components || []) cited.add(id);
for (const r of merged.requirements) for (const id of r.supports || []) cited.add(id);
for (const j of merged.journeys) for (const s of j.steps) for (const id of s.components || []) cited.add(id);
for (const l of merged.legacy) for (const id of [...(l.legacy_components || []), ...(l.replacement_components || [])]) cited.add(id);
report.standalone = [];
report.orphans = [];
for (const c of merged.components) {
  if (referenced.has(c.id)) continue;
  (cited.has(c.id) || c.details?.standalone_reason ? report.standalone : report.orphans).push(c.id);
}

for (const id of report.orphans) report.errors.push(`orphan component ${id}: no relationship and no citation`);

// Plane references must exist in the live snapshot.
const allPlane = new Set();
for (const kind of ARRAYS) for (const item of merged[kind]) for (const p of item.plane || []) allPlane.add(p);
for (const p of allPlane) if (!planeById.has(p)) report.warnings.push(`Plane reference ${p} not found in plane-live.json`);

// Evidence documents must exist at the baseline (repo paths only).
const evidenceDocs = new Map();
for (const kind of ARRAYS) for (const item of merged[kind]) {
  const refs = [...(item.evidence || [])];
  for (const s of item.steps || []) refs.push(...(s.evidence || []));
  for (const t of item.transitions || []) refs.push(...(t.evidence || []));
  for (const e of refs) {
    const doc = /^github:/.test(e.doc) ? e.doc.trim() : e.doc.split('#')[0].trim();
    if (!evidenceDocs.has(doc)) evidenceDocs.set(doc, { doc, citations: 0, cited_by: new Set(), dates: new Set() });
    const entry = evidenceDocs.get(doc);
    entry.citations += 1;
    entry.cited_by.add(`${kind}:${item.id}`);
    if (e.date) entry.dates.add(e.date);
  }
  if (!item.evidence || item.evidence.length === 0) report.errors.push(`${kind} ${item.id} has no evidence`);
}
for (const doc of evidenceDocs.keys()) {
  if (/^(plane|github):/.test(doc)) continue;
  if (!existsSync(join(repoRoot, doc))) report.warnings.push(`evidence document not found in worktree: ${doc}`);
}

// Confidentiality scan over the serialised dataset.
// Covers everything the bundle ships: the dataset, the Plane snapshot and the fragment notes.
const serialised = JSON.stringify({ merged, plane, fragments: report.fragments });
const leakPatterns = [
  [/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/g, 'email address'],
  [/\/home\/[A-Za-z0-9_-]+/g, 'absolute home path'],
  [/Local Sites\//g, 'LocalWP filesystem path'],
  [/(?:password|passwd|secret|api[_-]?key|token)\s*[:=]\s*["']?[A-Za-z0-9_\-]{8,}/gi, 'credential-like assignment'],
  [/\b(?:\d{1,3}\.){3}\d{1,3}\b/g, 'IPv4 address'],
  [/\b(?:sk|pk)_(?:live|test)_[A-Za-z0-9]{8,}/g, 'payment key'],
];
for (const [re, label] of leakPatterns) {
  const hits = [...new Set(serialised.match(re) || [])];
  // Version strings such as 3.6.0.9 look like IPv4; skip those that are known plugin versions.
  const real = label === 'IPv4 address' ? hits.filter((h) => !merged.components.some((c) => c.version === h)) : hits;
  if (real.length) report.errors.push(`confidentiality: ${label}: ${real.slice(0, 5).join(', ')}`);
}

// JSON Schema validation (Ajv is a dev dependency; see package.json).
const output = {
  meta: {
    generated_at: new Date().toISOString(),
    repository: 'https://github.com/Carpe-Diem-Media/vgnova',
    baseline_commit: process.env.VGN_BASELINE || git('rev-parse', 'origin/main') || 'UNKNOWN',
    build_head: git('rev-parse', 'HEAD') || 'UNKNOWN',
    plane_observed_at: plane.observed_at,
    evidence_snapshot_default: '2026-11-19',
    authorities: [
      'docs/architecture/business-discovery/VGNOVA_BUSINESS_GRILLING_REQUIREMENTS_REGISTER_v0.2.10.md',
      'docs/architecture/foundation-reconciliation/VGNOVA_FOUNDATION_RECONCILIATION_REGISTER_v0.1.10.md',
      'docs/architecture/foundation-reconciliation/VGNOVA_FOUNDATION_EXECUTION_REGISTER_v0.1.0.md',
      'plane:VGN',
    ],
    note: 'Derived, dated representation. The business register, reconciliation register and Plane remain the authorities.',
  },
  ...Object.fromEntries(ARRAYS.map((k) => [k, merged[k].map(({ _fragment, ...rest }) => ({ ...rest }))])),
};

try {
  const require = createRequire(join(root, 'package.json'));
  const Ajv2020 = require('ajv/dist/2020').default;
  const ajv = new Ajv2020({ allErrors: true, strict: false });
  const validate = ajv.compile(readJson(join(root, 'architecture-data.schema.json')));
  if (!validate(output)) {
    for (const e of validate.errors.slice(0, 200)) {
      const [, kind, idx] = e.instancePath.split('/');
      const id = output[kind]?.[Number(idx)]?.id ?? '';
      report.errors.push(`schema ${e.instancePath} (${id}) ${e.message}${e.params?.allowedValues ? ' ' + JSON.stringify(e.params.allowedValues) : ''}${e.params?.additionalProperty ? ' ' + e.params.additionalProperty : ''}`);
    }
  }
  report.schema = 'validated with Ajv 2020-12';
} catch (err) {
  report.schema = `NOT RUN: ${err.message.split('\n')[0]}`;
  report.errors.push('schema validation did not run; install dev dependencies with npm ci');
}

// ---------------------------------------------------------------- outputs
const sources = [...evidenceDocs.values()].map((e) => {
  const repoDoc = !/^(plane|github):/.test(e.doc);
  return {
    doc: e.doc,
    blob: repoDoc ? git('rev-parse', `HEAD:${e.doc}`) : null,
    citations: e.citations,
    dates: [...e.dates].sort(),
    cited_by: [...e.cited_by].sort(),
  };
}).sort((a, b) => b.citations - a.citations);
output.meta.sources = sources.map(({ doc, blob, citations }) => ({ doc, blob, citations }));

const countBy = (xs, key) => xs.reduce((acc, x) => { acc[x[key]] = (acc[x[key]] || 0) + 1; return acc; }, {});
const summary = {
  components: merged.components.length,
  components_by_type: countBy(merged.components, 'type'),
  relationships: merged.relationships.length,
  requirements: merged.requirements.length,
  requirements_by_confirmation: countBy(merged.requirements, 'confirmation'),
  gaps: merged.gaps.length,
  gaps_by_action: countBy(merged.gaps, 'action'),
  lifecycles: merged.lifecycles.length,
  journeys: merged.journeys.length,
  legacy: merged.legacy.length,
  roadmap: merged.roadmap.length,
  evidence_documents: sources.length,
};
report.summary = summary;

// Validation counts shown on the overview; the full report stays in data/validation-report.json.
const validation = {
  schema: report.schema,
  errors: report.errors.length,
  warnings: report.warnings.length,
  orphans: report.orphans.length,
  standalone: report.standalone.length,
  duplicates: report.duplicates.length,
  derivedEdges: report.derivedEdges,
};

// A failed build writes only the report, so invalid data never replaces the last good outputs.
if (!report.errors.length) {
  writeFileSync(join(root, 'architecture-data.json'), JSON.stringify(output, null, 1) + '\n');
  writeFileSync(join(root, 'evidence-register.json'), JSON.stringify({ meta: output.meta, sources }, null, 1) + '\n');
  writeFileSync(join(root, 'gap-register.json'), JSON.stringify({ meta: output.meta, counts: summary.gaps_by_action, gaps: output.gaps }, null, 1) + '\n');
  writeFileSync(join(root, 'roadmap-data.json'), JSON.stringify({ meta: output.meta, packages: output.roadmap, plane }, null, 1) + '\n');
  writeFileSync(join(root, 'data', 'bundle.js'),
    '// Generated by scripts/build-data.mjs. Do not edit by hand.\n' +
    `window.VGN_DATA = ${JSON.stringify({ ...output, plane, summary, validation, fragments: report.fragments.map(({ file, fragment, counts, agent_notes }) => ({ file, fragment, counts, agent_notes })) })};\n`);
}
writeFileSync(join(root, 'data', 'validation-report.json'), JSON.stringify(report, null, 1) + '\n');

console.log(JSON.stringify(summary, null, 1));
console.log(`schema: ${report.schema}`);
console.log(`derived edges: ${report.derivedEdges}, standalone (cited, no edges): ${report.standalone.length}, orphans: ${report.orphans.length}`);
console.log(`errors: ${report.errors.length}, warnings: ${report.warnings.length}, duplicates: ${report.duplicates.length}, aliases applied: ${report.aliasesApplied}`);
for (const e of report.errors.slice(0, 60)) console.log('  ERROR ' + e);
if (process.argv.includes('--warnings')) for (const w of report.warnings) console.log('  WARN  ' + w);
process.exitCode = report.errors.length ? 1 : 0;
