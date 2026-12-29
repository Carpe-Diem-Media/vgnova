# Featured content workflow

After the separately authorised runtime update and topic archive placement, staff can select one published, password-free product, Masteriyo course or Tickera event per topic pillar in the existing Featured Content Manager. Confirm that the reviewed controls and templates are active before relying on this workflow. Runtime changes, template placement and test fixtures require separate authorisation and before-images.

The manager controls are **Uitgelig: Nuwe Jy**, **Uitgelig: Geloof**, **Uitgelig: Self**, **Uitgelig: Werk en Geld**, **Uitgelig: Ouerskap**, **Uitgelig: Huwelik** and **Uitgelig: Mensstories**. The separate **Leefstyl: Ou instelling** is a retained legacy control, not an eighth canonical topic pillar.

An article's Primary Topic selects the pillar. Without a Primary Topic, its direct topics must all belong to one pillar. An article with no canonical topics can use a supported legacy category during the transition. Ambiguous or invalid canonical classifications show no promotion. A topic archive uses its own topic context, not an article in its loop. Unpublished, password-protected, missing or unsupported destinations do not appear.

For an event promotion, maintain the event in Tickera, link its existing Person through Event Participation and link its ticket product using the native Tickera product settings. Select the intended event or product in Featured Content Manager.

## Change and withdraw a selection

If the optional recommendation exclusions below are active, use two articles classified as `editorial` for the replacement check. Other article classifications should show no promotion.

1. Choose the affected pillar and record its current selection and the URLs of two representative articles, its topic hub and an article in an unrelated pillar. Use one article assigned directly to the root and one assigned to a child topic where available. Record the unrelated article's current promotion as a control. Record any older placements that may use this selection separately.
2. **For a replacement**, change the appropriate **Uitgelig** field once in Featured Content Manager to the intended eligible destination and save. Check the two articles and the hub signed out. Each should show the new destination and the correct link. Expect **Koop nou** for a product, **Skryf in** for a course, or **Registreer nou** for an event. Confirm that the unrelated article still matches its recorded state. Leave the new selection in place unless you are restoring a staging test.
3. **For a withdrawal**, clear the affected **Uitgelig** field in Featured Content Manager and save. Revisit both articles and the hub signed out. The featured destination and its desktop and mobile slots should be absent. Confirm that the unrelated article still matches its recorded state.
4. **For an authorised staging test only**, run the approved checks above and restore the recorded selection only after confirming it is still the intended destination, is a published product, Masteriyo course or Tickera event, and has no password. Save and recheck the same pages. If it is no longer eligible, leave the field clear and report it to the responsible editor rather than restoring it.

If a result differs, record the field, destination, page URL, saved classification and observed result for the site maintainer. The selection itself does not establish automatic scheduling, expiry or fallback rules.

## Check legacy and partner placements separately

Check **Leefstyl: Ou instelling** and each affected older placement separately. The current canonical resolver does not map that control, and clearing an **Uitgelig** selection does not establish that older consumers have withdrawn a promotion. Record and report any remaining placement to the site maintainer. Do not change legacy fields or categories as part of this check.

Featured selection and a partner's commercial status or permission to display its identity are separate decisions. For commercial classification, partner status, identity withdrawal and checks of older partner placements, follow the [partner article workflow](vennoot-article-workflow.md). Check those placements independently of the featured slot.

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
