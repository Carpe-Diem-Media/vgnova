# Extraction contract for explorer data fragments

This file tells extraction agents how to write data fragments for the VG Nova Architecture Explorer. Each agent owns one fragment file under `docs/visualisation/vgnova/data/fragments/`. `scripts/build-data.mjs` merges all fragments into `architecture-data.json` and validates them against `architecture-data.schema.json`.

## Hard rules

1. Read-only research. Do not modify WordPress, the database, plugins, Bricks, Plane or GitHub. Do not run `git commit`, `git push`, branch or PR commands. Write only your own fragment file.
2. Record what the documents say. Do not invent requirements, lifecycle states, transitions, relationships, policies or approvals. If a fact is not in the sources, mark it `UNKNOWN` or leave the optional field out.
3. Authority precedence, highest first:
   1. `docs/evaluation/PARENT_REVIEW_NOTES_v0.1.0.md`, `docs/evaluation/REPORT_VALIDATION_v0.1.0.md`, `docs/evaluation/REPORT_NORMALISATION_v0.1.0.md` (parent corrections override child reports).
   2. `docs/architecture/foundation-reconciliation/VGNOVA_FOUNDATION_RECONCILIATION_REGISTER_v0.1.10.md` (latest cumulative reconciliation).
   3. `docs/architecture/business-discovery/VGNOVA_BUSINESS_GRILLING_REQUIREMENTS_REGISTER_v0.2.10.md` (owner-confirmed business requirements and unresolved decisions). Older register versions are superseded.
   4. `docs/architecture/foundation-reconciliation/VGNOVA_FOUNDATION_EXECUTION_REGISTER_v0.1.0.md` (roadmap).
   5. `docs/evaluation/00_MASTER_EVALUATION_v0.1.0.md`, then child reports `01`–`13`.
   6. Older architecture and implementation reports under `docs/architecture/`.
   Where sources conflict and no higher source resolves it, keep both claims in a `note` and do not pick one.
4. Status discipline:
   - A merged PR or source file is not runtime proof (`runtime_applied` stays `UNKNOWN` unless runtime evidence exists).
   - An active plugin is not completed functionality.
   - An existing CPT is not an accepted business model (`business_approved` stays `UNKNOWN`/`NO` unless the business register confirms it).
   - A stored relationship is not a verified journey.
   - Evidence is dated. The evaluation runtime snapshot is 2026-11-19 unless the document states otherwise. Use the date the fact was observed.
5. Confidentiality. Never copy credentials, tokens, keys, passwords, email addresses, phone numbers, personal names of private customers or learners, IP addresses, API endpoints with secrets, or absolute filesystem paths. Use repo-relative paths. Names of public Voelgoed contributors may appear only where the source documents already present them as public profile names; otherwise use counts.
6. JSON only. The fragment must parse with `JSON.parse`. No comments, no trailing commas.
7. Keep text short. `summary`, `description` and `note` fields: one to three plain sentences. Do not paste whole table rows.

## Fragment file shape

```json
{
  "fragment": "<your fragment name>",
  "agent_notes": ["free text: limitations, conflicts found, sources not read"],
  "sources_read": [{ "doc": "repo/relative/path.md", "sections": "§5.2, L393-432" }],
  "components": [],
  "relationships": [],
  "requirements": [],
  "gaps": [],
  "lifecycles": [],
  "journeys": [],
  "legacy": [],
  "roadmap": []
}
```

Include only the arrays your assignment covers. The object shapes are defined in `docs/visualisation/vgnova/architecture-data.schema.json`. Read that file before writing.

## Shared ID conventions

All component IDs are `prefix:name`. Use these exact forms so fragments from different agents connect.

| Prefix | Use | Examples |
|---|---|---|
| `actor:` | People who use the platform | `actor:visitor`, `actor:customer`, `actor:member`, `actor:learner`, `actor:attendee`, `actor:editor`, `actor:administrator` |
| `wp:` | WordPress core capabilities and stores | `wp:core`, `wp:users`, `wp:posts`, `wp:postmeta`, `wp:usermeta`, `wp:options`, `wp:terms`, `wp:roles-capabilities`, `wp:cron`, `wp:media-library`, `wp:rest-api` |
| `plugin:` | Installed plugins, by WordPress plugin directory slug | `plugin:woocommerce`, `plugin:woocommerce-subscriptions`, `plugin:advanced-custom-fields-pro`, `plugin:paid-memberships-pro`, `plugin:pmpro-woocommerce`, `plugin:pmpro-roles`, `plugin:pmpro-payfast`, `plugin:paystack-gateway-paid-memberships-pro`, `plugin:learning-management-system` (Masteriyo), `plugin:tickera`, `plugin:bridge-for-woocommerce`, `plugin:seating-charts`, `plugin:role-based-prices`, `plugin:terms-and-conditions`, `plugin:csv-export`, `plugin:fluent-crm`, `plugin:fluentform`, `plugin:fluent-smtp`, `plugin:fluent-security`, `plugin:easy-code-manager` (FluentSnippets), `plugin:voelgoed-platform-core`, `plugin:voelgoed-member-perks`, `plugin:automatic-css`, `plugin:frames-plugin`, `plugin:happyfiles-pro`, `plugin:admin-site-enhancements`, `plugin:jsm-show-post-meta`, `plugin:mcp-adapter`, `plugin:novamira`, `plugin:novamira-pro`, `plugin:woo-order-test`, plus Rank Math or others only if the inventory lists them as installed |
| `theme:` | Themes | `theme:bricks`, `theme:bricks-child` |
| `mu:` | MU plugins, by file stem | `mu:vg-masteriyo-course-products` |
| `snippet:` | FluentSnippets, by file stem | `snippet:9-acf-product-copy`, `snippet:10-vg-bricks-medewerker-queries` |
| `code:` | Platform Core and Member Perks modules | `code:platform-core-runtime`, `code:platform-core-journeyintent`, `code:platform-core-person`, `code:platform-core-taxonomy`, `code:platform-core-event`, `code:platform-core-product`, `code:member-perks-<module>`, `code:runtime-tools-<name>` |
| `cpt:` | Registered post types, by exact slug | `cpt:post`, `cpt:page`, `cpt:person`, `cpt:medewerker`, `cpt:vennoot`, `cpt:event_participation`, `cpt:product_contribution`, `cpt:tc_events`, `cpt:mto-course`, `cpt:product`, `cpt:shop_order`, `cpt:shop_subscription`, `cpt:vg_perk`, `cpt:uitsending`, `cpt:kompetisie`, `cpt:kompetisie_entry` |
| `tax:` | Registered taxonomies, by exact slug | `tax:content_topic`, `tax:content_category`, `tax:editorial_format`, `tax:editorial_collection`, `tax:product_cat`, `tax:event_category`, `tax:person_type`, `tax:event_role`, `tax:product_role`, `tax:medewerker_rol`, `tax:medewerker_groep` |
| `acf:` | ACF field groups by key, and options pages | `acf:group_vg_article_people`, `acf:group_vg_course_people`, `acf:options-vg-company` |
| `tpl:` | Bricks templates and components | `tpl:772-medewerker-single`, `tpl:component-6b463f` |
| `entity:` | Logical business entities without their own CPT, or stored in plugin tables | `entity:woo-order-line`, `entity:fulfilment`, `entity:pmpro-membership`, `entity:member-benefit`, `entity:benefit-claim`, `entity:masteriyo-enrolment`, `entity:masteriyo-section`, `entity:masteriyo-lesson`, `entity:ticket-type`, `entity:ticket-instance`, `entity:attendee`, `entity:broadcast-series`, `entity:broadcast-episode`, `entity:podcast-episode`, `entity:digital-library-item`, `entity:entitlement` |
| `ident:` | Identity concepts for the identity view | `ident:wp-user`, `ident:woo-customer`, `ident:pmpro-member`, `ident:masteriyo-learner`, `ident:tickera-attendee`, `ident:canonical-person`, `ident:legacy-medewerker`, `ident:vennoot`, `ident:fluentcrm-contact` |
| `ext:` | External providers and services | `ext:paystack`, `ext:payfast`, `ext:smtp-provider`, `ext:cloudflare`, `ext:gtm`, `ext:ga4`, `ext:meta-pixel`, `ext:github`, `ext:plane`, `ext:localwp` |
| `ops:` | Operational services | `ops:wp-cron`, `ops:runtime-mutation-coordinator`, `ops:backups`, `ops:monitoring` |
| `rel:` | Relationship IDs | `rel:<source-name>--<type>--<target-name>` |

If you need an ID that another agent owns (for example a relationship agent pointing at `plugin:woocommerce`), use the form above and do not define that component yourself. If you need a logical node nobody else will create (for example `entity:woo-order-line`), define it in your fragment as a component with `type: "entity"`.

Requirement IDs, gap IDs, lifecycle IDs, journey IDs and legacy IDs are plain IDs. Reuse the source register's own row IDs (`ED-01`, `LC-12`, `LEG-07`) where they exist. For gaps, prefix with your fragment name when no register ID exists (`gap-commerce-01`).

## Status object

```json
{
  "visual": "verified | implemented | partial | missing | decision | unknown",
  "marker": null,
  "source_confirmed": "YES | PARTIAL | NO | UNKNOWN | NOT_APPLICABLE",
  "source_merged": "...",
  "runtime_applied": "...",
  "behavior_verified": "...",
  "business_approved": "...",
  "migration_ready": "...",
  "launch_ready": "...",
  "note": "one sentence on the scope of the evidence"
}
```

- `visual` guide: `verified` only when the sources record observed verification within a stated scope; `implemented` when it exists in source or runtime but behaviour is not fully verified; `partial` when only part exists; `missing` for a confirmed missing requirement, defect or blocker; `decision` when an owner decision is outstanding; `unknown` when evidence is insufficient.
- `marker`: `legacy`, `proposed` or `deferred`, else `null`.
- Default every dimension you cannot evidence to `UNKNOWN`. `launch_ready` and `migration_ready` are `NO` or `UNKNOWN` unless a source explicitly says otherwise.

## Evidence references

```json
{ "doc": "docs/evaluation/02_PLUGIN_INVENTORY_v0.1.0.md", "loc": "§3 L61-98", "date": "2026-11-19", "note": "optional" }
```

Every component, relationship, requirement, gap, lifecycle, journey, legacy entry and roadmap package needs at least one evidence reference. Use `plane:VGN-57` or `github:PR#98` as the `doc` for Plane or GitHub evidence.

## Type-specific `details` shapes for components

- plugin / custom_plugin / mu_plugin / theme: `{ "slug", "entrypoint", "author", "native_responsibility", "data_authority", "related_adapters": [ids], "config_gaps": [], "overlaps": [], "inspection_date" }`
- code_module / snippet: `{ "source_location" (repo-relative or "runtime-only"), "runtime_location_class" ("plugin", "mu-plugin", "fluentsnippets", "child-theme", "runtime-only"), "hook_mechanism", "native_dependency": [ids], "consumers": [], "responsibility", "deployment_status", "parity" ("BOTH_CONFIRMED", "CONFLICT", "RUNTIME_ONLY", "SOURCE_ONLY", "UNKNOWN") }`
- cpt: `{ "slug", "label", "registration_owner", "public": true|false, "internal": true|false, "archive_url", "single_url", "taxonomies": [tax ids], "acf_groups": [acf ids], "relationship_dependencies": [ids], "record_count", "record_count_date", "record_count_note", "bricks_consumers": [], "lifecycle", "outstanding": [] }`
- taxonomy: `{ "slug", "label", "kind" ("semantic", "commercial", "format", "collection", "event_product", "role", "media_internal", "legacy", "plugin_internal", "competition", "broadcast", "partner", "membership"), "hierarchical": true|false, "registration_owner", "attached_to": [cpt ids], "term_count", "assignment_count", "terms": [ { "slug", "name", "id", "children": [ ... ] } ], "primary_topic_note" }`
- acf_group / options_page: `{ "key", "title", "group_id", "location", "applies_to": [ids], "source_classification", "repo_json_source" (repo-relative path or null), "db_managed": true|false|null, "active": true|false, "fields": [ { "key", "name", "label", "type", "return_format", "multiple", "min", "max", "required", "conditional_logic", "targets": [ids], "bidirectional": "target field key or null", "consumers": [] } ], "discrepancies": [] }`
