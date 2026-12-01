# VGN-58 Person Event replay staging plan

## Source and native controls

Tickera 3.6.0.9 renders native date fields from `TC_Event` metadata. Better Events unslashes and sanitizes the editor values in `includes/addons/better-events/index.php`, then writes the same text as metadata. The two values have no special conversion in the save switch. The upcoming widget compares against `wp_date('Y-m-d H:i')`; `TC_Events::get_hidden_events_ids()` uses `strtotime` and the site-local timestamp path. Under staging UTC these consumers can interpret a South African editor value two hours late. This affects the provider widget and hide-after-expiration consumers when their options apply. Leave provider behavior, settings and stored dates alone.

Use the independent `group_vg_event_replay.json`. Existing Product source Event and Course–Product purchase mappings remain separate. Export/read back the exact group only, one optional ID, no reverse. Preserve Event Landing group 1913 and PR #91.

## Signed Bricks application, separately authorized

Capture Person Single 1734, Event Landing group 1913, existing ACF JSON/runtime provenance and protected fingerprints. Deploy the reviewed artifact only after exact authorization. Sync only the replay group after collision recheck. Keep section xydzjy hidden while preparing.

- Reuse xydzjy / hxnaoe. In its authorized signed Posts Query Editor return `EventParticipationBricks::person_event_query((int) get_queried_object_id(), false)` using its full namespace. The source callback checks the outer Person and computes exact Event IDs. Use published query status and native result-count condition on the whole section after verification.
- Add one Previous section titled Kyk vorige geleenthede using the same callback with true. Reuse the current Event card design and bind its sole replay CTA to the explicit ACF Post Object Course permalink. Use original Event title, date and image. Do not link a hidden Event route from the replay card.
- For Event role rendering, resolve the exact current Person and outer Event pair through `find_pair_ids()`, restrict to active canonical participation records and render that record's `event_role` terms within its loop. Prove nested loop context and exact pair and role binding before activation; an Event post's own terms do not express the Person role.
- Product role verification is separate. Use `associations_for_person()` and the existing Product People mode. Do not map Event roles to Product roles. Preserve all Course role sections.
- Keep all eligible results accessible until a native continuation passes. Leave the existing fail-closed condition in place if signing, role/CTA bindings, or public eligibility cannot be proved.

## PE-007 fixture and rollback

Use one owned synthetic Person, Tickera Event, Event Participation, and Masteriyo Course. Capture exact IDs and before-images before editing. Test 09:00 SAST = 07:00 UTC, no two-hour overrun, before/at end, ongoing, equal timestamps, multi-day, missing/malformed/reversed dates, cancellation by withdrawal, postponement, ended without replay, ended with replay despite ordinary ticket expiry, Course withdrawal, inactive participation, non-public or password-protected endpoints, contextual Event role, Course CTA, empty sections and unrelated exclusion. Verify both cold and repeated views. A Product role retest requires an independently authorized Product/Contribution fixture if read-only cases are insufficient.

No transactions. Use scoped cron/mail/HTTP containment. Inventory unavoidable Tickera child records and follow VGN-75. Withdraw, clear the owned replay relationship, remove owned participation and child records in dependency order, remove fixtures and exact jobs, and verify routes, references, metadata and fingerprints. Restore containment. On rollback restore captured Bricks configuration, remove only the newly imported ACF group after clearing owned data, and use the separately authorized PE-008 recovery path for any artifact rollback. Preserve FCM, Member Perks, HappyFiles, legacy links and the seven Person mappings.
