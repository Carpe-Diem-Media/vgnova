# Local authoring baseline for VGN-86 through VGN-89

These are readbacks of the registered LocalWP site. The document map pairs
Bricks element arrays with their existing template type and conditions. It is
a reference for a reviewed restoration on the same site. It does not authorize
saving a template or moving database records between sites.

## NATIVE CAPABILITY REVIEW

WordPress owns posts, hierarchy and publication. ACF Pro Local JSON provides
the fields. Bricks 2.5 owns the layouts, native filters, loops and existing
components. Keep the installed ACSS classes and Frames dependencies. WooCommerce
owns products, variations and cart state. The programme and competition FluentSnippets adapters
and their boundaries are described in the [programme](../programmes/README.md)
and [competition](../competitions/README.md) guides. No new CPT or provider.

| Plane | Existing documents | Scope |
| --- | --- | --- |
| VGN-86 | 124 | Accepted Alpha and Boston product template only. The separate multi-panel pilot still needs a quantity display fix and design approval. |
| VGN-87 | 614, 1090, 1127, 2899, 2541, 1859 | LIVE, series, episode, podcast hub and Topic listings. VISION-12/13, BIZ S1 and A. |
| VGN-88 | 1859, 2658 | Nuwe Jy Topic 349, programme directory 2650 and descendants. BIZ P-01–05. |
| VGN-89 | 2575, 2577, 2701 | Competition archive, single and draft campaign Page. VISION-15, BIZ K-01–05. |

## Verify before use

From the repository root, run `python3 site-code/foundation/verify-local.py`
with the registered wp-nova wrapper. It reads the nine documents, compares
the active child-theme ACF files and checks the three stored snippet bodies.
It normalizes only the directory prefix on the old Bricks placeholder SVGs
in 124. The original serialized product tree hashes to
`95a1b1263a7ace08c664ef4b210f4b51fadb5aa9ecc7f6390d7ef3c7cc822089`.
Resolve {WP_CONTENT_DIR} against the installed theme before preparing a
sanitized plan. Never send that placeholder to Bricks as a literal path.

These checks do not assert database sync, active snippet status, provider
rights or browser acceptance. Build and verify Platform Core separately using
the [canonical instructions](../voelgoed-platform-core/README.md). The plugin
artifact excludes ACF, snippets, templates, shared components and editorial data.

## Restore only with separate authority

1. Check the registered target, existing global classes, component IDs, Page
   hierarchy, terms and preview IDs. Back up affected records, conditions,
   ACF pointer and database groups, snippet metadata and original trees.
   Capture current digests. Stop for intervening edits or unresolved IDs.
2. Under PE-007 preserve the full ACF generation. Dry-run only the episode,
   programme and competition groups. Check the existing database definitions
   before syncing any approved difference. Follow each domain guide for
   provider checks. Snippet metadata starts in draft. Local IDs 12, 13, 14 and 16
   map to programme, readers-choice, competition and broadcast respectively.
   Before enabling 16, restore the ACF episode, series and season groups and
   their taxonomies. Verify channel terms Voelgoed Live (`live`) and Podsendings
   (`podsendings`) and formats Audio (`audio`) and Video (`video`). Install the
   [broadcast body](../fluent-snippets/vg-broadcast.php) using its
   [draft metadata](../fluent-snippets/vg-broadcast.meta.json) in FluentSnippets.
   After authorized activation, refresh rewrite rules and verify navigation
   and publication safeguards with the VGN-87 acceptance script. Do not
   enable the fictional Mailpit ballot outside its authorized local test.
3. Use the approved Bricks frontend operation for the target, preserving
   conditions and page status. Template 124 retains its separate exact-plan
   writer and recovery rules. Do not publish 2701 or recreate the fixtures.
   Recheck readback and the affected journeys. For rollback restore only
   owned changes against matching after-digests, including synced database
   settings. Preserve editorial data.

## Episode editing

Under **Uitsendings**, open **Series** and add a series. Choose its home channel, give it a name and slug, then optionally add a description, artwork, presenters and listening links. The series channel controls its directory and URL. Use the series description for the directory. Metadata such as listening links does not connect a distribution account.

For seasonal shows, open **Seasons** and create a term with a distinct name such as `Twintig20 S2`. Select its series and enter the season number. Start episode numbering at 1 each season. Continuous series can leave the season blank.

Create one episode. Choose a series, its optional season, one or both channels and the available formats. Assign shared Topics and ordered Mense credits. Use the same record for a broadcast with an audio edition. Select an independent origin for an original podcast or link a distinct source for an adaptation. Keep the permalink when moving through scheduled, live, replay and archived states. The podcast directory lists published episodes selected for Podsendings. VGN-66 owns player, distribution and access verification.

Include the series home channel. For a podcast, include Audio and a podcast origin. For a shared broadcast with an audio edition, select both channels. Leave origin blank for a broadcast without a podcast. Save new or corrected drafts before publishing in the block editor. Quick Edit and scheduled publication check the saved classifications.

Move assigned episodes before deleting a season or changing its series. Move episodes and seasons before deleting a series. Channels and formats are fixed because their names and slugs drive navigation and listings.

### Local staging record, 23 December 2026

The owner approved replacing the transitional model on LocalWP, superseding VGN-87's earlier exclusion of destructive taxonomy work for this migration. VISION-12/13, BIZ S1 and A-01–05 govern the distinction between public broadcasts and podcast editions. No external syndication or access changes were made.

WordPress stores the episode and native term relationships. ACF Pro 6.8.1 manages the CPT, taxonomies and fields. Bricks 2.5.1 supplies the channel loops, pagination and season and Topic filters. [FluentSnippets 16](../fluent-snippets/vg-broadcast.php) checks cross-field relationships and provides podcast series paths because a native taxonomy has one rewrite base. Keep tag clouds disabled on series and format. The installed ACF version uses that setting for Quick Edit. Refresh rewrite rules after approved installation.

- Channels `live` and `podsendings` and formats `audio` and `video` are terms. The public podcast Page 2920 uses template 2899. The header 77, examples on Page 612 and media component were updated in the staging database.
- Fictional published examples 602, 604 and 607 demonstrate Twintig20 seasons 1 and 2. Praatpod 605 demonstrates a seasonal podcast, and Luisterlys 609 has no season. Their numbers and Topics demonstrate navigation only. The draft examples 2618, 2620 and 2622 represent independent, derived and shared episodes. Test people 2614 and 2616 remain drafts. Replace these examples before real-data acceptance.
- The Topic exports include the existing live article filters, pagination and featured template 2892 from the pre-edit readback of 1859. The new episode loop is separate from those article queries. Template 2541 covers other Topics.
- Run `python3 site-code/runtime-tests/vgn87-unified-editor-acceptance.py` against the registered staging fixtures. The native WordPress term feed is separate from a podcast distribution feed. See [retirement evidence](../../docs/architecture/LEGACY_DECOMMISSION_REGISTER.md#22-broadcast-series-and-type-taxonomies).

## Programme fixtures

The opening Nuwe Jy LMS challenge is 50 Dae Uitdaging. Applications and the
makeover are separate. Walk in Faith stays off-site. VGN-67 and VGN-68 retain
the participant and competition execution gates.
