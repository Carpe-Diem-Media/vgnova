# Editorial Dimensions Implementation — Task 4B

**Verified:** 2026-10-15
**Scope:** `editorial_format` and `editorial_collection` for standard `post` only.

## Ownership and source control

ACF Pro owns both taxonomy definitions and the `Editorial Classification` field group. No taxonomy registration was added to Voelgoed Platform Core, theme PHP, or FluentSnippets. Task 4B originally introduced the three JSON files under `site-code/editorial-dimensions/acf-json/`. Task 5B later consolidated them into the shared `site-code/acf-json/` directory without changing their configuration.

The tracked ACF Local JSON definitions are:

- `site-code/acf-json/taxonomy_editorial_format.json`
- `site-code/acf-json/taxonomy_editorial_collection.json`
- `site-code/acf-json/group_vg_editorial_classification.json`

The active Bricks Child theme's ACF JSON directory is:

```text
/home/jcschoeman96/Local Sites/voelgoed-novamira/app/public/wp-content/themes/bricks-child/acf-json
```

For a stabilized checkout, that directory is a symlink to this repository's shared `site-code/acf-json/`. ACF Local JSON reads and writes through that path. ACF Pro owns the definitions, Git Local JSON is their canonical source-controlled representation, and the WordPress database holds the runtime records. The ACF JSON sync command is the explicit bridge between Git files and those database records. A file changing in Git does not update an existing database record until ACF sync runs. The current pre-merge staging symlink temporarily targets the Task 5B feature worktree; its exact target and the required post-merge transition are recorded in [Person Foundation Implementation](PERSON_FOUNDATION_IMPLEMENTATION.md) and the [Post-Task 5B snapshot](POST_TASK_5B_CURRENT_STATE.md).

At verification time ACF's runtime records reported `source: db`. ACF's runtime taxonomy payloads and the JSON files matched for all persisted registration properties. The field group location and every source-defined field property also matched. ACF adds runtime metadata when it loads fields (`ID`, `prefix`, `value`, `menu_order`, `id`, `class`, `parent`, `_name`, `_valid`); these are generated record/runtime values, not source configuration. The database `ID`, ACF validity marker, and modification timestamp are likewise excluded from the parity comparison.

### Fresh-environment setup

Use this order for a new Local or staging checkout. Run WP-CLI commands from the WordPress root. Set `VG_REPO_ROOT` to the checkout root and `VG_WP_ROOT` to the WordPress root.

1. Check out the Git revision that contains the three tracked JSON files listed above under `site-code/acf-json/`.
2. Make the active theme's `acf-json` path point to the repository folder. If the path does not exist, create the symlink. If it already exists, verify that it resolves to the repository folder and repair it before continuing if it does not.

   ```sh
   ACF_JSON_LINK="$VG_WP_ROOT/wp-content/themes/bricks-child/acf-json"
   ACF_JSON_SOURCE="$VG_REPO_ROOT/site-code/acf-json"
   mkdir -p "$VG_WP_ROOT/wp-content/themes/bricks-child"

   if [ -L "$ACF_JSON_LINK" ]; then
     test "$(readlink -f "$ACF_JSON_LINK")" = "$(readlink -f "$ACF_JSON_SOURCE")" || exit 1
   elif [ ! -e "$ACF_JSON_LINK" ]; then
     ln -s "$ACF_JSON_SOURCE" "$ACF_JSON_LINK"
   else
     printf '%s\n' "Inspect the existing acf-json directory before continuing." >&2
     exit 1
   fi

   test "$(readlink -f "$ACF_JSON_LINK")" = "$(readlink -f "$ACF_JSON_SOURCE")"
   ```

   This creates the link only when the destination is absent. If a directory or a link to a different location exists, stop and inspect it. Preserve any unique JSON files before correcting the path.
3. Check the ACF JSON state, then dry-run and sync only the two taxonomy records and the editorial field group. Apply each sync only when its dry-run identifies the expected key and intended `Create` or `Update` action. If a key is missing or the proposed action is unexpected, stop and fix the JSON path or source before continuing. If ACF reports that a key is already in sync, no sync is needed for that key.

   ```sh
   wp acf json status --type=taxonomy --detailed
   wp acf json status --type=field-group --detailed

   wp acf json sync --type=taxonomy --key=taxonomy_editorial_format --dry-run
   wp acf json sync --type=taxonomy --key=taxonomy_editorial_collection --dry-run
   wp acf json sync --type=field-group --key=group_vg_editorial_classification --dry-run

   # After reviewing all dry-runs, apply only keys that showed the expected Create or Update action.
   wp acf json sync --type=taxonomy --key=taxonomy_editorial_format
   wp acf json sync --type=taxonomy --key=taxonomy_editorial_collection
   wp acf json sync --type=field-group --key=group_vg_editorial_classification
   ```

   Skip an apply command for any key already in sync. The installed ACF CLI returns "No syncable item found" for an already-synced key, with a non-zero exit status. Do not run an unfiltered sync as part of this setup. It could apply unrelated pending ACF JSON records.
4. Verify both taxonomies register before running the seeder:

   ```sh
   wp eval 'foreach (["editorial_format", "editorial_collection"] as $taxonomy) { if (! taxonomy_exists($taxonomy)) { WP_CLI::error("Taxonomy not registered: " . $taxonomy); } } WP_CLI::success("Both editorial taxonomies are registered.");'
   ```

   If either taxonomy is missing, stop and correct the ACF JSON path or sync result. Do not run the seeder before registration succeeds.
5. Seed only the approved format terms:

   ```sh
   wp eval-file "$VG_REPO_ROOT/site-code/editorial-dimensions/seed-editorial-format-terms.php"
   ```

6. Verify final source/runtime parity. `wp acf json status` must show the three Task 4B records as in sync. Compare the runtime ACF taxonomy and field-group properties with the tracked JSON, excluding generated runtime IDs and metadata described above. Confirm the term state is `article`, `video`, and `audio` for `editorial_format`, with no `editorial_collection` terms or editorial post relationships.

The `wp acf json status` and targeted `sync` commands use ACF Pro's WP-CLI JSON workflow, available in ACF 6.8 and later. This environment runs ACF Pro 6.8.1 and WP-CLI 2.12.0. The targeted dry-run commands were accepted here and reported the Task 4B records already in sync, so no database sync was run during this documentation revision. See [ACF Local JSON](https://www.advancedcustomfields.com/resources/local-json/), [WP-CLI JSON status](https://www.advancedcustomfields.com/resources/wp-acf-json-status/), and [WP-CLI JSON sync](https://www.advancedcustomfields.com/resources/wp-acf-json-sync/).

## Taxonomy configuration

Both taxonomies are flat, ACF-owned, and attached to `post` only. They have `public = false`, `publicly_queryable = false`, rewrite disabled (`rewrite = false` at runtime), no query variable, no navigation-menu or tag-cloud exposure, and `show_ui = true` for governed term administration. Their native taxonomy meta boxes are disabled so the ACF field group is the only post-editor control.

`editorial_format` has the closed approved vocabulary:

| Slug | Editor label |
|---|---|
| `article` | Artikel |
| `video` | Video |
| `audio` | Oudio |

The source-controlled seeder is `site-code/editorial-dimensions/seed-editorial-format-terms.php`. Run it in WP-CLI with `wp eval-file /path/to/vgnova/site-code/editorial-dimensions/seed-editorial-format-terms.php`. It is idempotent, creates no post relationships, and stops without changing terms if it finds a same-slug/name conflict or any unapproved format term. If a run stops after some approved terms were created, a rerun recognizes those terms and creates only the missing approved ones. It never seeds `editorial_collection`.

`editorial_collection` currently has no terms. Future terms require a reviewed collection list and must be created through the governed ACF/WordPress term-management workflow. Editors cannot add either taxonomy's terms from the post editor.

## Editor controls

One ACF group named **Editorial Classification** is located only on `post`.

- **Formaat** is an ACF taxonomy field using a radio control. It loads and saves `editorial_format` relationships, returns term IDs, has no default, is not required, and has inline term creation disabled.
- **Versameling** is an ACF taxonomy field using a multi-select control. It loads and saves `editorial_collection` relationships, returns term IDs, is optional, and has inline term creation disabled.

The authoritative classification source is the WordPress taxonomy relationship. `Save Terms` (`save_terms = 1`) writes the selected terms to the post's taxonomy relationship, and `Load Terms` (`load_terms = 1`) loads the post's taxonomy terms into the ACF control, as described in [ACF's Taxonomy field documentation](https://www.advancedcustomfields.com/resources/taxonomy/). ACF may also persist its normal field value in post meta. That meta is implementation residue or cache, not a second authoritative classification system. Downstream code and queries must use `tax_query`, `get_the_terms()`, `wp_get_object_terms()`, or equivalent WordPress taxonomy APIs. Do not query ACF post-meta values as the canonical editorial classification.

The blank format state is intentional. The eventual one-format invariant is not globally enforced until the existing corpus has been reviewed and backfilled. There is no automatic `article` assignment or inference from content or legacy categories.

The WordPress core `post_format` taxonomy was left untouched.

## Runtime verification

Verified through Novamira/WP-CLI against `localhost:10039` (WordPress 7.1.3, ACF Pro 6.8.1):

- Both taxonomies are registered for `post` only, flat, private, non-queryable as public term pages, and have no rewrite rules.
- The editor group is active and located on standard posts only. Runtime ACF registration and field properties match the tracked Local JSON source as described above.
- A `WP_Query` `tax_query` for each taxonomy completed without error. Both returned zero posts because the final relationship count is zero. Bricks' query integration accepts WordPress taxonomy queries; its query implementation converts configured `tax_query` values into WordPress query arguments. No Bricks filters, templates, or listing UI were added.
- The post permalink structure remains `/content/%postname%/`. No editorial taxonomy rewrite rules exist.
- `editorial_format` contains exactly the three terms above and has zero relationships. `editorial_collection` contains zero terms and zero relationships.
- `content_topic` remains at 55 terms and 7 relationships across 7 objects. `content_category` remains at 13 terms and 8 relationships across 7 objects, matching the pre-task runtime snapshot.

## Controlled QA fixture

One temporary draft post, ID `1222`, was used and permanently deleted after verification. In the browser editor, the post saved with no format selected; the saved post had no editorial relationships. Assigning `article` created exactly one format relationship. Switching to `video` replaced `article`, leaving only `video`. The collection control remained empty throughout. The format assignment was removed and the draft was permanently deleted. No collection term was created.

The final runtime check confirmed that post `1222` no longer exists and both editorial taxonomies have zero relationships. The authenticated browser session was obtained through Novamira's credential-free temporary access flow; no credentials were requested.

## Tests and verification

The standalone automated coverage is in `site-code/editorial-dimensions/tests/run-editorial-dimensions-tests.php`. It checks taxonomy and field-group configuration, post-only scope, disabled public routing, ACF field cardinality and requiredness, no default, inline term governance, conflict handling, complete and partial rerun behavior, empty collection seeding, and the absence of relationship writes or unrelated ACF definitions.

The standalone test runner uses PHP 8 syntax. The staging runtime used for this verification runs PHP 8.5.3.

Commands run for this task:

```text
php site-code/editorial-dimensions/tests/run-editorial-dimensions-tests.php
php -l site-code/editorial-dimensions/seed-editorial-format-terms.php
php -l site-code/editorial-dimensions/tests/run-editorial-dimensions-tests.php
git diff --check
```

The Platform Core test suite was also run at baseline and passed (`66 content topic tests passed`). Platform Core was not modified.

## Non-goals and legacy status

No production posts were classified or backfilled. No collection terms were proposed or created. `content_topic`, `content_category`, commercial classifications, access/membership systems, URLs, templates, and unrelated entity models were not changed. Editorial flags and campaign context remain deferred. The legacy decommission register was not updated because this implementation did not advance any `content_category` removal gate or make a legacy item newly obsolete.

## Commercial context and explicit partner attribution

VGN-58 defines flat, post-only `commercial_context` through ACF Local JSON.
The single radio reads and writes native term relationships. There is no
default term, native taxonomy metabox, REST taxonomy control, rewrite or term
archive. The `article_vennoot` Post Object returns one Vennoot ID. Reverse
presentation reads this field directly. Legacy `manual_vennoot`,
`hide_vennoot_blok` and `linked_vennoot_kategorie` retain their display roles.

### Activation sequence

Use the reviewed Platform Core artifact and the two exact ACF keys
`taxonomy_commercial_context` and `group_vg_article_commercial_context`.
Apply them as one coordinated release while Article publishing is paused.
Dry-run the targeted ACF JSON syncs and verify effective registration before
seeding. Run WP-CLI `eval-file site-code/editorial-dimensions/seed-commercial-context-terms.php`
as a child of the PE-007 coordinator for `vgnova-local-10039`. It uses the
existing closed-vocabulary seeder pattern to validate the full existing set
before writing. The approved slug and label pairs are `editorial` /
Redaksioneel, `promosie` / Promosie, `leefstyl` / Leefstyl and
`eie-promosie` / Eie promosie. A failed insert can leave a subset of approved
terms. Correct the reported issue and rerun. Conflicting terms are preserved
for review. The seeder writes no Article relationships. Verify source/runtime
parity and unchanged legacy fingerprints before reopening publication.

### Publication contract

An editor saves classification and, for Leefstyl, attribution on an
unpublished draft first. An actor with the existing WordPress publish
capability can publish or schedule that saved draft. A governed publication
must have exactly one approved native commercial term. New Leefstyl
publication requires one explicit Vennoot that is a published, password-free
Vennoot with exactly one stored status, `active`. Promosie, Eie promosie and
Editorial can publish without attribution. A CTA cannot set classification.

The guard validates stored facts before WordPress writes public or future
status, and rejects a conflicting commercial payload in the same request.
Pause or expiry makes a Vennoot ineligible for new active links or offers.
The saved attribution and historical paid Article remain intact, and ordinary
edits to that Article remain possible. To change commercial facts on a live
Article, withdraw it to draft, save the changes and publish again. Withdrawal
and draft preparation do not require classification. Existing posts that are
already public with no commercial relationship may remain public and receive
ordinary editorial edits. This exception applies only while public. Historical
drafts and republication follow the same saved-draft contract as other new
publication. The rule uses persisted status and relationships, with no date
cutoff or mutable grandfathering marker. Any exception for a withdrawn
historical Article needs separate approval.

### Supported write paths

| Path | Guard and recovery |
| --- | --- |
| Classic Article editor and ACF 6.8.1 | Save draft, then publish or schedule. ACF saves from `save_post`, after WordPress writes the status. `wp_insert_post_data` requires valid saved facts and checks the submitted ACF fields for changes before that write. An invalid attempt returns an actionable conflict response. |
| Block editor and WordPress REST posts | `rest_pre_insert_post` returns a structured conflict for a supported status write that conflicts with saved facts. The final core write guard also runs. The taxonomy and field group are not REST controls. Prepare commercial facts through the supported ACF editor before invoking REST publication. |
| Quick Edit and bulk edit | Native commercial Quick Edit and taxonomy controls are disabled. Core status writes still go through the guard. Bulk operations are per Article. Earlier valid rows may succeed before a later rejected row. |
| WP-CLI and approved integrations | Use guarded `wp_insert_post` or `wp_update_post`, with a separate draft save for facts, inside PE-007 for administrative operations. Direct `wp_publish_post`, `set_post_type` and raw DB writes bypass the respective guards and are outside this contract. |
| Scheduled publication | Platform Core dispatches the native `publish_future_post` job through the guard before WordPress calls `wp_publish_post`. Policy conflicts log the post ID and reason and leave it scheduled for manual correction. Recognised transient failures use the same native job identity, retry after at least 60 seconds and stop ten minutes after the saved due time. The dispatcher preserves an existing job and rechecks withdrawal before scheduling and after a successful retry write. An expired window requires explicit correction and rescheduling. |
| Direct term and attribution mutations | Native pre-write hooks protect public Article relationships and attribution. Vocabulary mutation is limited to exact approved insertions and non-identity term edits. Public term/attribution changes and permanent deletion are rejected before the protected write. Withdraw first. Use ACF or supported APIs instead of rewriting attribution by metadata row ID. |

Publication and the guarded fact writes share an Article lock. A new Leefstyl
publication also locks the qualifying Vennoot through its eligibility check
and the status write. Attribution changes lock the old and new partner IDs
under the Article lock. Permanent deletion or conversion through supported
WordPress saves requires an exact no-reference check under that same partner
lock. Draft, future, published, private and trashed Article references count.
An inactive partner remains a valid historical identity. Orphaned or
converted endpoints fail continuing Leefstyl validation. Clear the approved
Article edges before authorised fixture deletion. Retry if the row is busy.
Draft saves may still fail partway through separate WordPress operations. Re-read the stored term and
attribution, correct them in draft, and retry publication. No status write
depends on a later successful ACF save. Repository tests exercise the hook
contract. Real editor and concurrent runtime proof remain staging acceptance
items.

### Native discovery and scheduler boundaries

Read-only preflight on LocalWP site `nAZNpFs99` found a public,
searchable, REST-enabled Vennoot type with no archive, the native
`WP_Sitemaps_Posts` provider, no external object cache and `WP_CACHE` off.
Scope the partner predicate to native main search, REST post search,
public Vennoot REST queries and the Vennoot sitemap. Mixed search retains
other entity types. These queries bypass result-ID caching so changes to
`vennoot_status` take effect on the next query. Authorised editorial
REST access and existing unmarked legacy placement queries retain their
own rules. Legacy snippet 3 still permits category fallback to an unset
status and its manual override can present an external partner link
without the new active eligibility check. Preserve that display until its
campaign consumer is migrated under a separately reviewed placement change.

Inspected WordPress 7.1.5 and installed plugin callers. The core
`check_and_publish_future_post()` path is delegated through the existing
Platform Core dispatcher. The installed Admin and Site Enhancements
missed-schedule module also contains a direct `wp_publish_post` call.
No active callbacks were observed on LocalWP. Reconfirm that module and
other bypass writers are disabled before applying the commercial release.
Existing dispatcher behavior for an initial unreadable row, where type and
due time are unknown, is shared with Product Contribution. The bounded
commercial retry applies once a commercial row and due time can be identified.
No unrestricted WP-Cron run is needed for verification.

### Bricks application and verification

- Scope ordinary new listings by applying `vg-commercial-editorial-query` to
  the Posts loop. It opts into exactly one positive `editorial` term. Blank,
  unknown and multi-term records are excluded. Legacy, unmarked, featured
  placement and search queries retain their behavior.
- The staging Vennoot sample matched the native single rewrite under
  `/content/vennoot/` with Bricks content template ID 0. Prepare one
  Vennoot-only Bricks single using `vennoot_logo`, `vennoot_short_description`
  and `vennoot_url`. Add the approved disclosure. Use
  `vg-vennoot-articles-query` on its related Posts loop. It binds the current
  Vennoot, requires published Leefstyl and compares the exact stored ID.
  Use `vg-article-active-vennoot-link` on the canonical Article link populated
  by the ACF Post Object. Keep historic credit separate from active links.
  The source removes an ineligible Vennoot from the frontend main singular
  result and scopes native public Vennoot REST single and collection reads.
  WordPress still controls authenticated editor access. Anonymous HTTP status, body, link and offer suppression must still
  be proven after application.
- The staging `/mense/` rewrite resolved to a Person archive with Bricks
  content template 369. Preserve that archive until its rendered behavior is
  verified. Extend Person Single 1734 without replacing its seven native
  Article/Course loops. Use the existing `vg-person-products-query` and
  `vg-person-products-section` markers. For Events, evaluate a Bricks Posts
  Query Editor loop using `EventParticipationRepository::events_for_person()`
  with the current Person ID, published `tc_events` and a no-results sentinel
  for an empty ID list. Contextual roles come from owning Participation or
  Contribution records, not Person Type. No additional reverse data store is
  needed. Verify this native integration before proposing an adapter.

Approved commercial configuration and the source guard remain one release
boundary. Apply only after independent review and applicable runtime
authorisation. Capture current Bricks and ACF before-images. Use the six
approved synthetic fixtures and reuse a commercial Article to test Eie
promosie. Test actual editor saves and anonymous routes with request-local
cron, mail and HTTP controls. Restore only touched configuration on failure,
remove exact owned fixture IDs after the full run, and confirm no remaining
references, fixture schedules, routes or temporary controls. Do not exercise
new Event/Product fixture flows without their separate allowance.


### Final activation and fixture matrix

1. Verify the reviewed artifact digest and runtime identity. Under PE-008 and
   PE-007, capture plugin and ACF before-images plus exact Bricks settings,
   conditions and element trees. Pause Article publication during integration.
2. Apply the exact reviewed Platform Core artifact and the two keyed ACF
   synchronizations. Verify registration and seed only the four terms through
   the coordinated command. Compare effective JSON, native relationships and
   legacy fingerprints. Abort and restore scoped before-images on a mismatch.
3. Retain archive 369, Person single 1734 and its seven role sections.
   Apply the existing Person Product markers and verify native reverse Event
   query feasibility without new Event or Product fixtures. Create the one
   Vennoot single and apply the canonical Article link, exact related Leefstyl
   query and positive editorial query only to their intended consumers.
4. Reuse the six approved fixtures: one Person, editorial Article, Course,
   Vennoot, Leefstyl Article and Promosie Article. Reclassify the isolated
   Promosie fixture to test Eie promosie. Prove supported editor saves,
   historic attribution on pause and expiry, correct related content, protected
   deletion and conversion, and the native dispatcher under isolated delivery.
   Test active, paused, expired, blank, invalid, private despite active and
   renewed active across cold and repeated WordPress search, REST search,
   partner REST, core sitemap and anonymous direct routes. Compare unrelated
   result types and legacy placement fingerprints.
5. Withdraw fixture Articles, clear their authoritative edges, cancel only
   fixture-specific jobs and remove exact records in dependency order. Verify
   routes, native term and attribution references, schedules and temporary
   controls are clear. Confirm baseline legacy fingerprints and restore any
   changed configuration if the gate fails.
