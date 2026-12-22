// Shared graph model for the VG Nova Architecture Explorer.
// Loaded as a classic script by the page and imported by scripts/export-diagrams.mjs.
// It turns the dataset into node and edge lists per view; it never adds facts.
(function (root) {
  const CUSTOM_CLASSES = new Set(['custom_plugin', 'mu_plugin', 'snippet', 'platform_core']);

  const isCustom = (c) => CUSTOM_CLASSES.has(c.classification) || c.id === 'theme:bricks-child' || /^code:/.test(c.id);
  const isLegacy = (c) => c.canonical === 'legacy' || c.status?.marker === 'legacy';
  const isInternal = (c) => c.canonical === 'internal' || c.details?.internal === true;

  // Which component types each graph view starts from. Edges come from the
  // relationship `views` list plus the type rule below.
  const VIEW_NODES = {
    plugins: (c) => ['plugin', 'custom_plugin', 'mu_plugin', 'theme', 'wp_core', 'external', 'operation'].includes(c.type),
    cpt: (c) => ['cpt', 'taxonomy', 'acf_group', 'options_page', 'bricks_template'].includes(c.type),
    erd: (c) => ['cpt', 'entity', 'storage', 'taxonomy'].includes(c.type) && !isInternal(c),
    identity: (c) => ['identity', 'actor'].includes(c.type) || ['cpt:person', 'cpt:medewerker', 'cpt:vennoot', 'cpt:event_participation', 'cpt:product_contribution'].includes(c.id),
    code: (c) => ['code_module', 'snippet', 'mu_plugin', 'custom_plugin'].includes(c.type) || c.id === 'theme:bricks-child',
  };

  function passes(c, f) {
    if (!f) return true;
    if (f.domain && c.domain !== f.domain) return false;
    if (f.visual && c.status?.visual !== f.visual) return false;
    if (f.dimension && f.dimValue && (c.status?.[f.dimension] || 'UNKNOWN') !== f.dimValue) return false;
    if (f.origin === 'custom' && !isCustom(c)) return false;
    if (f.origin === 'native' && isCustom(c)) return false;
    if (f.canon === 'legacy' && !isLegacy(c)) return false;
    if (f.canon === 'canonical' && c.canonical !== 'canonical') return false;
    if (f.canon === 'transitional' && c.canonical !== 'transitional') return false;
    if (f.canon === 'proposed' && !(c.canonical === 'proposed' || c.status?.marker === 'proposed')) return false;
    if (!f.internal && isInternal(c)) return false;
    return true;
  }

  function build(view, data, f = {}) {
    const byId = new Map(data.components.map((c) => [c.id, c]));
    const pick = VIEW_NODES[view];
    if (!pick) return { nodes: [], edges: [] };
    const seed = new Set(data.components.filter((c) => pick(c) && passes(c, f)).map((c) => c.id));
    const edges = [];
    const nodes = new Set(seed);
    for (const r of data.relationships) {
      const inView = (r.views || []).includes(view);
      const both = seed.has(r.source) && seed.has(r.target);
      if (!(both || (inView && (seed.has(r.source) || seed.has(r.target))))) continue;
      const s = byId.get(r.source); const t = byId.get(r.target);
      if (!s || !t) continue;
      // A filtered-out neighbour may appear only as context for an in-view edge, and only if it passes the filters too.
      if (!seed.has(r.source) && !passes(s, f)) continue;
      if (!seed.has(r.target) && !passes(t, f)) continue;
      nodes.add(r.source); nodes.add(r.target);
      edges.push(r);
    }
    // Drop unconnected nodes in dense views unless asked to keep them.
    const linked = new Set(edges.flatMap((e) => [e.source, e.target]));
    const keep = [...nodes].filter((id) => f.keepIsolated || linked.has(id) || view === 'identity');
    return { nodes: keep.map((id) => byId.get(id)), edges };
  }

  // Domain-to-domain relationship counts for the overview graph.
  function domainGraph(data) {
    const byId = new Map(data.components.map((c) => [c.id, c]));
    const counts = new Map();
    for (const r of data.relationships) {
      const a = byId.get(r.source)?.domain; const b = byId.get(r.target)?.domain;
      if (!a || !b || a === b) continue;
      const key = a < b ? `${a}|${b}` : `${b}|${a}`;
      counts.set(key, (counts.get(key) || 0) + 1);
    }
    return [...counts.entries()].map(([k, n]) => { const [a, b] = k.split('|'); return { a, b, n }; });
  }

  function roadmapGraph(data) {
    const ids = new Set(data.roadmap.map((p) => p.id));
    const edges = [];
    for (const p of data.roadmap) for (const d of p.depends_on || []) if (ids.has(d)) edges.push({ id: `dep:${d}->${p.id}`, source: d, target: p.id });
    return { nodes: data.roadmap, edges };
  }

  root.VGNGraph = { build, domainGraph, roadmapGraph, isCustom, isLegacy, isInternal, passes, VIEW_NODES };
})(typeof window !== 'undefined' ? window : globalThis);
