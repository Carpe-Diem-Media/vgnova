# VG Nova architecture explorer

`VG_NOVA_ARCHITECTURE_EXPLORER.html` is a standalone, offline page that maps the VG Nova platform. It shows the plugins, post types, taxonomies, ACF field groups, relationships, identities, journeys, lifecycles, custom code, requirements, gaps, legacy items and the foundation roadmap. Every item links to the document lines that support it.

The page is a derived, dated view. It is not an authority. When the page and a source disagree, the source wins. The authorities are:

- the business requirements register v0.2.10, for owner-confirmed requirements and open business decisions;
- the foundation reconciliation register v0.1.10, for component, evidence and lifecycle reconciliation;
- Plane project VGN, for work item state.

The foundation execution register v0.1.0 supplies the roadmap packages. In the 2026-11-19 evaluation, `docs/evaluation/PARENT_REVIEW_NOTES_v0.1.0.md` corrects the child reports 01 to 13, and the extraction applied those corrections. `architecture-data.json` lists every cited document under `meta.sources` with its git blob at the baseline commit.

## Open it

Open `VG_NOVA_ARCHITECTURE_EXPLORER.html` in a browser. It is one self-contained file of about 2 MB, with the styles, libraries, data and scripts inlined. It needs no server, no network and no build step, and it works from disk or from any viewer that serves the file on its own. The page makes no network requests, and the render test confirmed that.

Links to source documents open the file in your checkout, so they work only when the page sits in the repository. A second link opens the same file on GitHub at the baseline commit recorded in the data.

## What each view answers

| View | Question it answers |
|---|---|
| 01 Executive overview | What exists in each domain and layer, and what to do next |
| 02 Plugin ecosystem | Which plugin owns which data and behaviour |
| 03 Post types | Which post types exist, who registers them, which fields and templates they use |
| 04 Taxonomies | The seven `content_topic` roots, how Primary, Direct and Effective Topics work, and the legacy `content_category` |
| 05 ACF inventory | Every field group and field, with targets, bidirectional pairs and recorded source discrepancies |
| 06 Entity relationships | How records link, by storage mechanism, with no SQL foreign keys implied |
| 07 Identity and Mense | How accounts, customers, members and public People relate, and why a customer is not a public Person |
| 08 Journeys | Nine end-to-end journeys, with each step and hand-off marked verified or not |
| 09 Lifecycles | States, transitions, guards and side effects |
| 10 Custom code | Platform Core modules, Member Perks, snippets, the MU plugin and the child theme, with runtime-only code flagged |
| 11 Requirements coverage | Which owner-confirmed requirements have an implementation, and what remains |
| 12 Gap dashboard | Every finding classified by the action it needs, with a "what still needs to be built?" filter |
| 13 Redundancy and legacy | What each legacy item blocks, who consumes it and its stage in the eight-step decommission lifecycle |
| 14 Roadmap | Packages F-01 to F-15 and F-00, their dependencies and live Plane state |

Search in the top bar matches exact keys first. Try `content_topic`, `primary_author`, `cpt:mto-course`, `VGN-57` or `LC-28`. Press `/` to focus it. The URL holds the current view, filters and selection, so you can share a link to a filtered view.

## How to read the status colours

Each item has one summary colour, and each colour also has an icon and a text label.

| Colour | Meaning |
|---|---|
| Green | Verified within the scope the source states |
| Blue | Implemented in source or runtime, behaviour not verified |
| Amber | Partial |
| Red | Missing, a confirmed defect or a blocker |
| Purple | An owner decision is outstanding |
| Grey | Unknown, the evidence is insufficient |

A dashed outline marks a legacy, proposed or deferred item.

Behind the summary colour, each component and relationship records seven evidence dimensions. They are source confirmed, source merged, runtime applied, behaviour verified, business approved, migration ready and launch ready. Each dimension holds `YES`, `PARTIAL`, `NO`, `UNKNOWN` or `NOT_APPLICABLE`. The inspector shows all seven. The page never shows completion percentages.

These rules applied during extraction:

- A merged PR or source file does not prove runtime state.
- An active plugin does not mean the feature is complete.
- An existing post type does not mean the business model is approved.
- A stored relationship does not mean the journey is verified.

## Gap actions

| Action | Meaning |
|---|---|
| KEEP | Works as intended |
| CREATE | New build. Needs recorded evidence that WordPress, Bricks, ACF and the owning plugin cannot do it |
| CONFIGURE | Settings or content in existing tools |
| CORRECT | Fix a defect or a wrong record |
| INTEGRATE | Connect existing parts |
| VERIFY | Prove behaviour that may already work |
| DECIDE | An owner decision is outstanding |
| RECONCILE | Sources disagree and the record needs settling |
| DEFER | Parked until a named gate |
| LEGACY | Retire after consumers move |

The "what still needs to be built?" filter shows CREATE, CONFIGURE, CORRECT and INTEGRATE. At this snapshot it holds 16 items and CREATE holds none. No source records evidence that native tools are insufficient for an open gap.

## Files

| File | Contents |
|---|---|
| `VG_NOVA_ARCHITECTURE_EXPLORER.html` | The generated, self-contained page. Do not edit it by hand |
| `src/explorer.html` | The page template. It loads the separate files, so it also opens directly while you work on the page |
| `architecture-data.json` | The merged, validated dataset |
| `architecture-data.schema.json` | JSON Schema 2020-12 for the dataset |
| `evidence-register.json` | Every cited source document with its citation count and git blob |
| `gap-register.json` | Every gap with its action, severity, components and evidence |
| `roadmap-data.json` | Roadmap packages with the Plane snapshot |
| `diagrams/*.svg` | Static diagrams generated from the dataset |
| `data/fragments/*.json` | Extraction fragments, one per research area |
| `data/plane-live.json` | Plane VGN work item states, read on 2026-11-30 |
| `data/bundle.js` | The dataset wrapped for loading from `file://` |
| `data/validation-report.json` | The full build report |
| `data/EXTRACTION_CONTRACT.md` | The rules each fragment follows |
| `scripts/build-data.mjs` | Merges fragments, validates them and writes the outputs |
| `scripts/export-diagrams.mjs` | Writes `diagrams/*.svg` |
| `scripts/build-page.mjs` | Inlines the template's styles and scripts into `VG_NOVA_ARCHITECTURE_EXPLORER.html` |
| `scripts/graph-model.js` | Graph rules shared by the page and the diagram export |
| `scripts/explorer.js` | Renders the page |
| `styles/` | Design tokens and page styles |
| `vendor/` | Cytoscape.js 3.34.4, dagre 0.8.5 and cytoscape-dagre 2.5.0, with their licences |

## Rebuild the data

From this folder:

```sh
npm ci
npm run build
```

`npm run build` runs `scripts/build-data.mjs`, `scripts/export-diagrams.mjs` and `scripts/build-page.mjs` in that order. `npm run page` rebuilds only the page, after a change to the template, styles or page scripts.

These checks are errors. Any error stops the build with exit code 1, and the build then writes only `data/validation-report.json`, leaving the last good outputs in place:

- the merged data fails the schema, checked with Ajv;
- two fragments use one ID for different records;
- a relationship endpoint or a component reference in a gap does not exist;
- a component has no relationship, no citation and no recorded reason to stand alone;
- an item has no evidence;
- a CREATE gap has no native-insufficiency evidence;
- the bundle content, including the Plane snapshot and fragment notes, contains an email address, an absolute home path, a LocalWP path, a credential assignment, an IP address or a payment key.

These checks are warnings and do not stop the build:

- a Plane reference is missing from `data/plane-live.json`;
- a cited document is missing from the checkout;
- a gap cites a requirement that is not in the dataset.

Identical records under one ID merge their evidence and appear in the report as duplicates.

`npm run check` runs `scripts/build-data.mjs` alone, without the diagram export, and prints each warning.

The current build reports 0 errors and 2 warnings. Gaps CF-05 and CF-07 cite the business register rows S1-Q12B and S1-Q02, which are not requirement rows in this dataset.

## Keep it current

1. Change the source document first. The explorer follows the registers and never leads them.
2. Edit the fragment under `data/fragments/` that covers the area. Follow `data/EXTRACTION_CONTRACT.md`. Put parent-level corrections in `zz-parent-corrections.json`, which merges last.
3. Refresh `data/plane-live.json` from Plane when work item states matter, and update its `observed_at` date.
4. Run `npm run build` and fix every error.
5. Open the page, check the views you touched, and commit the fragments together with the regenerated outputs.

## Snapshot and limits

- Runtime evidence comes mostly from the 2026-11-19 evaluation snapshot. Plane states were read on 2026-11-30. Nothing newer was observed for this build.
- Requirement coverage is `unknown` for 63 of 89 requirements, because the sources do not trace them to an implementation.
- 36 of 45 lifecycles have no recorded transitions. The sources name them but do not define them.
- Record counts for post types are dated snapshots, and much of the content is temporary staging data.
- The ACF inventory holds 28 groups and 247 fields, matching the historical inventory. Eight groups carry recorded discrepancies, such as ACF list and getter source labels that differ while effective database and JSON precedence stays open. The field inspector shows each discrepancy as recorded and does not resolve it.
- The page records only what the sources say. Where sources conflict and no higher source settles it, the record keeps both claims in a note.
