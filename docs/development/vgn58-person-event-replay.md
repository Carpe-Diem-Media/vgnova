# VGN-58 Person Event replay staging plan

## Source and native controls

Tickera 3.6.0.9 renders native date fields from `TC_Event` metadata. Better Events unslashes and sanitizes the editor values in `includes/addons/better-events/index.php`, then writes the same text as metadata. The two values have no special conversion in the save switch. The upcoming widget compares against `wp_date('Y-m-d H:i')`; `TC_Events::get_hidden_events_ids()` uses `strtotime` and the site-local timestamp path. Under staging UTC these consumers can interpret a South African editor value two hours late. This affects the provider widget and hide-after-expiration consumers when their options apply. Leave provider behavior, settings and stored dates alone.

Use the independent `group_vg_event_replay.json`. Existing Product source Event and Course–Product purchase mappings remain separate. Export/read back the exact group only, one optional ID, no reverse. Preserve Event Landing group 1913 and PR #91.

## Provider visibility and native query boundary

Tickera 3.6.0.9 Better Events saves the dates in `save_metabox_values()` and its Event status UI uses WordPress publish/private. The cancellation matches in installed Tickera are order/payment cancellation, not a separate Event state. Ordinary expiration is implemented by `TC_Events::get_hidden_events_ids()` for Better Events listings and ticket consumers. It stays out of replay eligibility per owner policy. Withdraw cancelled Events and reschedule with native dates. Do not assume a hidden Event's permalink remains available.

Masteriyo 3.5.1 native `templates/content-single-course.php` (and the alternate singular templates) returns early when the Course model's `is_visible()` fails. The replay guard therefore requires the WordPress public Course predicate and `masteriyo_get_course()->is_visible()`. The model covers catalog visibility and its native filter. It is distinct from enrolment, payment and lesson access. Verify the actual Bricks Course destination anonymously during staging acceptance.

A Bricks native Posts loop can render Events and order known IDs. Its standard query controls do not traverse the canonical Person participation repository, parse both Tickera wall-clock fields with validation, and apply the end/replay boundary. The small helper supplies IDs to the signed native Posts loop and keeps the rendering and pagination in Bricks.

## Separate application provenance

Platform Core assembly v1.5.0 produces the plugin artifact and manifest. The replay definition is independent ACF JSON. Before approval, record the exact published reviewed artifact ID, source commit, archive and manifest SHA-256, and expected runtime tree. These post-merge values do not exist for an unmerged candidate. Separately authorize the exact ACF source commit and file `site-code/acf-json/group_vg_event_replay.json` (SHA-256 `4db70b02b65543a3587861d0f54579da8c3dea13ce7a63e5f8471f1693c9b2ee` on this candidate).

Use the existing generation checkout under `~/projects/runtime/vgnova-acf-sources/<approved-commit>/site-code/acf-json`. Record the previous theme `acf-json` symlink target and inode, compare all existing JSON file hashes against the approved generation, and require precisely the replay file addition for this activation. Under PE-007 atomically switch the pointer to the approved immutable generation. Dry-run and then apply `wp acf json sync --type=field-group --key=group_vg_event_replay`. Stop on unrelated changes, unexpected dry-run actions or drift. Compare unaffected DB group definitions and file hashes before/after, including group 1913. Restore the prior pointer and remove only the newly imported group on authorized rollback. PE-007 covers these scripted mutations and fixture work. PE-008 governs the separately authorized artifact deploy and rollback. The plugin artifact does not carry the ACF JSON.

Complete a focused interactive Event and Course editor read-only check before ACF activation. The ACF and installed-source inventory has not established complete editor coverage.

## Signed Bricks application, separately authorized

Capture Person Single 1734, Event Landing group 1913, existing ACF JSON/runtime provenance and protected fingerprints. Deploy the reviewed artifact only after exact authorization. Sync only the replay group after collision recheck. Keep section xydzjy hidden while preparing.

- Reuse xydzjy / hxnaoe. In its authorized signed Posts Query Editor return `EventParticipationBricks::person_event_query(EventParticipationBricks::person_event_context_id(), false)` using its full namespace. The context helper requires a singular Person and a WP_Post queried object on the normal frontend. An authorized Builder call can use Bricks’ own preview target, which the query rechecks as a public Person. Other ambiguous or unsupported contexts return zero. Do not enable async continuation until its outer context is independently verified. The query computes exact Event IDs. Use published query status and native result-count condition on the whole section after verification.
- Add one Previous section titled Kyk vorige geleenthede using the same callback with true. Reuse the current Event card design and bind its sole replay CTA to the explicit ACF Post Object Course permalink. Use original Event title, date and image. Do not link a hidden Event route from the replay card.
- For Event role rendering, resolve the exact current Person and outer Event pair through `find_pair_ids()`, restrict to active canonical participation records and render that record's `event_role` terms within its loop. Prove nested loop context and exact pair and role binding before activation; an Event post's own terms do not express the Person role.
- Product role verification is separate. Use `associations_for_person()` and the existing Product People mode. Do not map Event roles to Product roles. Preserve all Course role sections.
- Keep all eligible results accessible until a native continuation passes. Leave the existing fail-closed condition in place if signing, role/CTA bindings, or public eligibility cannot be proved.

## PE-007 fixture and rollback

Use one owned synthetic Person, Tickera Event, Event Participation, and Masteriyo Course. Capture exact IDs and before-images before editing. Test 09:00 SAST = 07:00 UTC, no two-hour overrun, before/at end, ongoing, equal timestamps, multi-day, missing/malformed/reversed dates, cancellation by withdrawal, postponement, ended without replay, ended with replay despite ordinary ticket expiry, Course withdrawal, inactive participation, non-public or password-protected endpoints, contextual Event role, Course CTA, empty sections and unrelated exclusion. Verify both cold and repeated views. A Product role retest requires an independently authorized Product/Contribution fixture if read-only cases are insufficient.

No transactions. Use scoped cron/mail/HTTP containment. Inventory unavoidable Tickera child records and follow VGN-75. Withdraw, clear the owned replay relationship, remove owned participation and child records in dependency order, remove fixtures and exact jobs, and verify routes, references, metadata and fingerprints. Restore containment. On rollback restore captured Bricks configuration, remove only the newly imported ACF group after clearing owned data, and use the separately authorized PE-008 recovery path for any artifact rollback. Preserve FCM, Member Perks, HappyFiles, legacy links and the seven Person mappings.
