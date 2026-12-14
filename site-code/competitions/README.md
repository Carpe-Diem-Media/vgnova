# VGN-89 · Competition and campaign editor

[Plane VGN-89](https://app.plane.so/symphony-development/browse/VGN-89) covers authoring and public discovery. BIZ K-01 through K-05 and F-93 through F-97 define the scope. VGN-68 retains operational entry, consent, eligibility, judging, voting, payment, draw and prize acceptance. Neither a date nor a selection setting starts an operation.

## NATIVE CAPABILITY REVIEW

| Owner | Verified capability and decision |
| --- | --- |
| WORDPRESS_CORE | Native publication, passwords, title, body, image, revisions and site time. One post per edition. The end of an entry window does not remove the public record. |
| ACF_PRO | Local registration uses kompetisie, kompetisie_entry and required parent_kompetisie (single Post Object). The translated and older competition, competition_entry and kompetisie_inskrywing keys were absent. Keep all current keys, routes and the existing field. Both types had zero records before this test. |
| BRICKS | Archive and single conditions, native query loops, Topic links, product price tags and ACSS styling. A small adapter supplies selected IDs and evaluates public states. No new campaign type or entry engine. |
| Fluent Forms | An authorised form manager can select a form without copying it or displaying it. ACF saves the ID. An empty selection is valid during planning. A removed reference can be replaced. |
| WOOCOMMERCE | Products own prices, catalogue visibility and stock. Sold-out products follow store visibility settings. A sale or stock change never determines the competition stage. |
| PMPro | Keep membership access checks on linked records and competition routes. No paid permissions or new access levels. |
| TICKERA | No event is required for a cruise Page, external booking or competition. |
| MASTERIYO, WOOCOMMERCE_SUBSCRIPTIONS, CLOUDFLARE | No learning, billing, distribution or edge changes are needed. |

The current kompetisie_type term 60 is Inspirasie Vrou. It can group recurring editions without duplicating a competition. Leave content_category, HappyFiles terms and all existing entry relationships in place. Only the existing content_topic registration on kompetisie supplies public Topics. Use Mense for contributors such as judges. Entry subjects and nominees do not automatically become public profiles.

## Create an edition

1. Create a **Kompetisie** draft, with its own title, narrative, image and appropriate existing Topics. Reuse a competition type for recurring editions. Keep a one-off edition independent.
2. Enter opening and closing times in the WordPress site timezone, prize, rules and explicit rules version. Increment the version when changing rules. Keep WordPress revisions. Save the draft before publishing.
3. Choose self-entry, nomination or both. Select the intended Fluent Forms reference as a form manager. The admin-only entry record links to one edition through parent_kompetisie. A linked form is never embedded by this feature. Entry records cannot be published through normal editor saves.
4. Configure the applicable routes independently. A free entry, a genuine promotional product such as a digital magazine, a verified external booking bonus and proposed direct paid entry are separate decisions. Link the actual products on the edition. Do not infer eligibility from a link. A direct paid entry or chance-based draw requires separate legal, rules, payment-provider and execution approval.
5. Choose panel, public vote, hybrid or proposed draw. Optional judges and sponsors reference existing records. This does not register a voter, publish a nominee or start a draw. Programme Readers’ Choice has its own policy and is not bound here.
6. Publish the complete edition to show it. Before opening it reads **Binnekort**, from opening until just before closing it reads **Inskrywings oop**, then **Inskrywings gesluit**. Only a closed edition with an explicit release and a nonblank public announcement shows **Uitslag bekend**. Switch off release to withdraw the announcement. Keep private details out of public copy. Use draft status to withdraw an edition.

## Place it on a campaign Page

Use the campaign Bricks layout on an ordinary Page and enable **Veldtog**. Select the editions, VIP products and additional products in display order. Set or remove the independent external booking link. One Page may feature multiple editions, and an edition may appear on multiple Pages. The edition owns its promotional products. The Page automatically includes these once alongside its other offers. No product price is copied.

The #Girls-bootreis 2027 example uses the supplied landing page's MSC booking destination, 5–8 March itinerary, linked magazine and cabin prize scenario. VIP cabins and standard MSC bookings can coexist. The example does not activate any proposed bonus, purchase or competition mechanics. Inspirasievrou exercises a separate hybrid selection with self-entry and nominations.

## Installation and rollback

Use the VGNova coordinator for administrative writes. Preserve the active generation including prior local ACF work. Dry-run and sync only group_vg_competition_edition and group_vg_competition_campaign. Review and enable the vg-competition FluentSnippet. Use the local Bricks frontend MCP to apply archive.json to 2575, edition.json to 2577 and campaign.json to a dedicated Page, retaining existing conditions. Verify old digests before updates. Confirm the public archive at /kompetisie/ and single links. The archive retains its native main query. Local campaign Page 2701 and the test records are staging assets.

Run `php site-code/competitions/test.php` and `bash site-code/bin/check-source.sh`. Verify ownership before returning fixtures to draft. For rollback, withdraw the new placements, restore backed-up Bricks trees under digest control, deactivate only the new snippet and restore the previous ACF generation and database group state after checking intervening edits. Do not delete existing taxonomy terms, posts, entries or forms.
