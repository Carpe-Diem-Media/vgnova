# Featured content workflow

After the separately authorised runtime update and topic archive placement, staff can select one published product, course or event in the existing Featured Content Manager field for a topic pillar. Assign an article a Primary Topic or direct topics under one pillar. An article with no canonical topics continues to use its legacy category during the transition. Ambiguous or invalid canonical classifications show no promotion. Password-protected and unpublished destinations do not appear.

For an event promotion, maintain the event in Tickera, link its existing Person through Event Participation and link its ticket product using the native Tickera product settings. Select the intended event or product in Featured Content Manager. Record the existing selection before a staging test and restore it afterwards. Runtime changes, template placement and test fixtures require separate authorisation and before-images.

## Optional recommendation exclusions (VGN-65 / VGN-86)

Source draft only. The separate [FluentSnippets PHP source](../../site-code/fluent-snippets/vg-featured-eligibility.php)
requires reviewed installation and cache qualification before use. It leaves the
pinned VGN-84 updater and the stored selections alone.

1. In Featured Content Manager, choose one public destination for the pillar.
   Use the course itself for learning, never its hidden checkout product. Use
   a Tickera event with valid start and end times for registration. The end
   time is the event boundary in Johannesburg, not a new campaign schedule.
2. Keep the existing Bricks Featured Content Block on the Article and Topic
   templates. Its tags, sidebar, CTA and query use the same ACF selection.
   This slice only admits explicitly editorial Articles and the existing Topic
   placement. Leave unclassified, Promosie, Leefstyl and self-promotion placements
   out pending separate commercial decisions. Partner credits remain independent.
3. For additional offers, edit **Product data → Linked Products** on the
   source product. Select Upsells for the product page and Cross-sells for the
   cart. Use the native Woo sections or their Product Collection equivalents.
   Keep native order and limits. An empty result stays empty. No related-product
   ranking, hand-picked block, article text or account action is changed.

The exclusions use PMPro destination access and the exact PMPro Woo level,
active Masteriyo enrolment or a pending course payment, and current Woo download
rights for the signed-in account. A Woo-backed course needs a reciprocal product
mapping. An available variation can keep a parent visible. Woo stock holds and
backorder rules apply per option. A ticket product must also point to a current
event. An event link does not promise available seats. Checkout remains final.

A past order, a matching email, a ticket bought for someone else and another
tier are not proof of current ownership. There is no physical repeat-purchase
ban, ticket-holder inference, upgrade decision, automatic fallback or new grant.
No article destination type is added to the three supported by FCM.

Before any activation, verify the configured providers and mapping, inspect
the actual Bricks placements, and check signed-in HTML bypasses every shared
page and fragment cache in both viewer orders. The snippet requests private
no-store HTML before rendering for signed-in viewers. If headers are already
sent or caching is forced, it skips those HTML filters. Public product REST
responses stay unchanged. The cart cross-sell filter covers direct Woo Store v1
cart routes and the same getter when WordPress dispatches a cart action inside
a Woo Store v1 batch. Verify the outer batch response's cache headers separately.
The saved Cart Product Collection renders on the server. Check client refresh
after cart edits before relying on that placement. Recheck late changes to
stock and cached public cards at checkout. No serving or purge policy is changed
by this draft.

Run `php site-code/fluent-snippets/tests/featured-eligibility.php` for fictional
article, Topic, product and cart cases. This checks hook responses, not live
headers, shared caches, vendor configuration or a browser checkout.
