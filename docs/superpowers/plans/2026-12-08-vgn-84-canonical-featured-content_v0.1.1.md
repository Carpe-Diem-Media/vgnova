# VGN-84 — Canonical featured content integration v0.1.1

Status: source implementation approved with bounded corrections (VGN-84 comment cdd82be2). This plan grants no source-merge, runtime-write or deployment authority.
Gate basis: owner-cited Master Gate comments on VGN-59, VGN-65 and VGN-29 (not re-read; Plane MCP returned 401 on 2026-12-08). The VS1 FCM preflight (`FCM_RULING=ADAPT`, no competing feature system) requires that gate before implementation.
Scope sources: VGN-65 (F-09 editorial discovery and commercial placement), VGN-63 (F-07 events), VGN-29 (editorial admin flows), VGN-51 (Tickera event landing template). F-01/F-02 models preserved. F-03, payment and entitlement blockers remain for their own acceptance boundaries.

## 1. Current state (evidence)

| Area | Current implementation | Evidence |
|---|---|---|
| Event authority | Tickera `tc_events`; dates/location in Tickera meta; `event_category` for type | `docs/evaluation/09_EVENTS_TICKETING_v0.1.0.md` §4 |
| People on event | Event Participation (`event_participation` CPT); person field accepts `person` only. Runtime has one Person (1705) | `site-code/acf-json/group_vg_event_participation_details.json:43-45`; register §15 |
| Topics on event | `content_topic` already registered on `tc_events`; Primary Topic optional for events | `ContentTopicTaxonomy.php:18-24`, `ContentTopicRoles.php:523` |
| Ticket products | Native Tickera–Woo bridge: product `_tc_is_ticket=yes`, `_event_name=<event ID>` | `09_EVENTS_TICKETING_v0.1.0.md` §4 (products 842, 844, 845, 846 → event 763) |
| Featured Content Manager | ACF options page `featured-content-manager`, group 633, eight single Post Object fields (product, mto-course, tc_events). Historical values: 542/534/531 on Nuwe Jy/Geloof/Self; capture current values before runtime changes | fields: `04_ACF_RELATIONSHIPS_v0.1.0.md:291-302`; values: `LEGACY_DECOMMISSION_REGISTER.md` §7 |
| FCM resolver | Runtime-only FluentSnippet `2-vg-article-dynamic-tags.php`. Resolves the **first `content_category` term** → field via slug map (lines 38-97). Feeds dynamic tags `{vg_featured_content_*}`, query var `vg_featured_content` (lines 231-248), body class, and hides slots with global classes `2ov4lg`, `z6jxrh` on `is_singular('post')` only (lines 250-266) | runtime file, read 2026-12-08 |
| Source control gap | That snippet has no copy in the repo | `grep` of repo, 2026-12-08 |

### Only blocking `content_category` dependency for this slice
`vg_article_get_featured_content_post_id()` reads `content_category`. Articles classified only with `content_topic`, and `content_topic` term pages, can't resolve a promotion. The other `content_category` consumers in register §1 aren't on this slice's path.

## 2. Native capability review

```text
WORDPRESS_CORE=taxonomy archives (content_topic term pages), term ancestry (get_ancestors). Sufficient for topic resolution.
BRICKS=Query Loop + dynamic tags + template conditions already consume the resolver. No new rendering needed.
ACF_PRO=existing FCM options page stays the single central selection. No new field group needed.
WOOCOMMERCE / TICKERA=native ticket-product link (_event_name) is authoritative. No new relationship.
PMPro / WOOCOMMERCE_SUBSCRIPTIONS / MASTERIYO=not involved.
OTHER=Platform Core ContentTopicRoles::get_primary_topic() already provides canonical Primary Topic.
CUSTOM_DEVELOPMENT=Small adapter only: change one resolver's input from content_category to content_topic.
```

## 3. Implementation delta (smallest path)

**D1. Topic-based resolver (source + runtime).** Change `vg_article_get_featured_content_post_id($context)` to resolve the pillar in this order:
1. A `content_topic` term context → that term. The query-var hook (snippet line 237) must take `get_queried_object()` when `is_tax('content_topic')`, not `get_the_ID()`.
2. Otherwise the post's Primary Topic (`_vg_primary_content_topic`, via the Platform Core `ContentTopicRoles` instance method `get_primary_topic()`), else resolve all direct terms to one supported root; conflicting, unmapped or invalid roots fail closed.
3. Walk up to the root ancestor and map the root slug through the existing seven-slug map (unchanged field names).
4. Transitional fallback: only if canonical assignment is known empty, use the current first-`content_category` lookup. Errors, invalid Primary and missing Platform Core fail closed. This keeps live articles working until migration (register §7 removal gate).

Keep the function names, dynamic tags, the `vg_featured_content` query var and all aliases, so existing Bricks consumers don't change. Extend the slot-hiding filter to apply on `is_tax('content_topic')`.
Ownership: the resolver lives in the FluentSnippet per project rule (FluentSnippets for snippets). Commit a source copy under `site-code/fluent-snippets/2-vg-article-dynamic-tags.php` so the change is reviewable in a PR. `site-code/bin/update-fluent-snippet.php` is hardcoded to `10-vg-bricks-medewerker-queries.php`; use a separate pinned updater for snippet 2 with executable pre/post hashes, wrapper integrity, identity, sibling and rollback checks. Runtime use requires separate authorisation.
Master Gate limits this slice to the existing pillar selection. Item override, exact curated, automatic exact match, parent traversal selection and global fallback remain in VGN-65.
Add resolver tests in `site-code/runtime-tests/`: Primary Topic, child-to-root walk, term archive, `content_category`-only fallback, and an article with both (topic wins). Update `fcm-self-featured-*` expectations recorded in the VS1 FCM preflight.

**D2. Topic page placement (runtime Bricks).** On the existing `content_topic` archive template, or the article archive template if it serves topic pages, place the existing Featured Content Block with query `vg_featured_content`. If no `content_topic` archive template exists, add a template condition to the existing archive template. Don't build a new template.

**D3. Event editor contextual links — assigned to VGN-85.** AGENTS.md §5 bars custom admin UI where native controls suffice. For this slice staff use native screens: Tickera product ticket settings, the `event_participation` list, and the FCM options page. VGN-85 owns any further investigation. Original idea, not authorised in this slice: Reduce context switching with native controls only:
- On `tc_events` edit screen: a read-only "Linked" panel listing ticket products (`_event_name = this ID`, edit links), Event Participation records (with "Add participant" prefilled via `post-new.php?post_type=event_participation&event=<ID>` if the ACF field accepts a default), and whether this event is the current FCM selection for its Primary Topic, with a link to the options page.
- Implement as one ACF `message` field or a small `add_meta_box` in the same snippet file. No data writes.

**D4. Synthetic fixture (runtime, staging content rule).** One published `[QA] Promo Event` `tc_events` with: Primary Topic `nuwe-jy` (or a child of it); the existing Person 1705 through Event Participation (a second Person requires the separately approved Person migration); one Woo ticket product linked natively. Select it in `featured_nuwe_jy` after capturing its before-image at execution. One `[QA]` article whose Primary Topic is a child of `nuwe-jy` and which has **no** `content_category`. Record every ID in the fixture inventory.

Not in scope: new merchandising levels (item override, exact-topic curated), new fields, Leefstyl mapping, `content_category` removal, payment, ticket issuance or customer communication.

## 4. Acceptance criteria

| ID | Criterion | Check |
|---|---|---|
| AC-1 | Event facts edited only on the `tc_events` record. Promotion output reflects title, date and image changes with no second edit. | Edit event title → reload article; new title renders |
| AC-2 | People are existing Person profiles selected through Event Participation. No duplicate profiles are created. | Count Person posts before and after = equal |
| AC-3 | Event has a Primary Topic and direct `content_topic` terms | `ContentTopicRoles::get_primary_topic(event)` returns the term |
| AC-4 | Ticket product is linked natively: `_tc_is_ticket=yes` and `_event_name` = event ID | Meta read |
| AC-5 | Single central selection: the event chosen once in FCM `featured_nuwe_jy` | Options value = event ID |
| AC-6 | Topic-only QA article (child of Nuwe Jy, no `content_category`) renders the event in the Featured Content Block (desktop + mobile slots) | Frontend fetch of article |
| AC-7 | `content_topic` Nuwe Jy hub (template 1859) page renders the same promotion | Frontend fetch of term page |
| AC-8 | Article in another pillar with an empty FCM field: slots hidden, no broken markup | Frontend fetch |
| AC-9 | Regression: existing `content_category`-only articles resolve their captured pre-change selections | Frontend fetch, 3 articles |
| AC-10 | Propagation: drafting or unpublishing the event removes the promotion everywhere; republishing restores it | Status toggle + fetch |
| AC-12 | Resolver tests pass for: Primary Topic, child-to-root walk, term archive, `content_category`-only fallback, and both-taxonomies (topic wins) | Test output |
| AC-13 | Staff admin: the full slice is configured with native screens only (event, participation, product, FCM), with no new admin UI; steps recorded in `docs/development/` | Walkthrough doc |
| AC-14 | Register §1, §7 and §9 updated to record the topic-based resolver and the remaining `content_category` fallback | Diff |
| AC-11 | Source copy of the changed snippet is in the repo and reviewed in a PR; runtime parsed executable equals the source copy (hash); wrapper hash recorded separately | compare parsed executable SHA-256 and record storage-wrapper SHA-256 |

## 5. Authorisations required (not assumed)

| Item | Authority needed |
|---|---|
| D1 source copy + PR | Normal branch/PR; independent review before merge (owner merges) |
| D1 runtime snippet edit, D2 Bricks template change and D4 fixtures | **Separate runtime-write authorisation** under `site-code/bin/vgnova-runtime-mutate.php` mutation session |
| Changing FCM field values (`featured_nuwe_jy`) | Included in runtime-write authorisation. Capture the actual prior value for rollback |
| Any `content_category` removal | Out of scope; register §1/§7 gates |

## 6. Rollback
Restore the snippet through the FluentSnippets API from the pre-change code hash, and restore the captured `featured_nuwe_jy` value. FluentSnippets 10.58 regenerates `updated_at` on every update, so rollback is semantic, not byte-identical. The updater verifies the exact code and its SHA-256, the stable metadata, the wrapper, the effective load settings, the published index entry, the absence of conflicting drafts and the sibling hashes. It permits only `updated_at` to differ and records the original and restored storage and index hashes. Remove D2 element and `[QA]` fixtures by inventory.

## 7. Open checks before implementation (runtime read-only)
- Read-only runtime inspection on 2026-12-08 found `featured_nuwe_jy` = 542 (`tc_events`, published), `featured_geloof` = 534 (`mto-course`, published), and `featured_self` = 531 (`product`, pending). The pending Self product is ineligible, so Self currently has no promotion. All other FCM selections were empty. Capture fresh before-images at execution; these observations are not rollback preimages.
- Bricks template 1859, "Nuwe Jy Discovery Hub", is the only `content_topic` archive template. Its condition is `content_topic::349`, with children excluded. The article slots `2ov4lg` and `z6jxrh` are in Bricks template 372, "Posts". Topic archive URLs use `/onderwerp/`. Use the Nuwe Jy hub and `featured_nuwe_jy` for the separately authorised fixture.
- The `body_class` sidebar flags remain limited to singular posts so topic hub layouts are unchanged. Whether the `event_participation` event field accepts a URL default remains a VGN-85 check.

## v0.1.1 gate corrections

VGN-84 owns this source slice. Topic archive context is the queried term, singular context is the queried post, including inside loops. A valid Primary wins; absent Primary requires one supported root across all assigned terms. Unknown, invalid or ambiguous results suppress promotion. Password-protected destinations are excluded. No new expiry policy is introduced. Capture actual option and resource before-images at the separately authorised runtime execution; historical values are not current preimages. D3 and prefill belong to VGN-85. This slice does not implement the full VGN-65 precedence model.

## Intended behaviour changes against the captured pre-image

- Promotion context exists only on single articles (`is_singular('post')`) and `content_topic` archives. Other archives and non-article singulars no longer resolve a promotion from a loop item or queried object, which prevents archive-loop leakage. Read-only Novamira inspection on 2026-12-08 found the featured slot classes `2ov4lg` and `z6jxrh` only in Bricks template 372 "Posts", the article single. Non-template page content was not scanned. A runtime read-only check of page-level Bricks content is part of the runtime acceptance step.
- `{vg_featured_object_cta_label}` returns an empty string when no promotion resolves (previously "Lees meer"). The slots are hidden in that state, so no visible CTA changes.
