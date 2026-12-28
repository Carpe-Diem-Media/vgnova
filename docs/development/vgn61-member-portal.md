# Member portal and offer workflow

[VGN-61 owner clarification](https://app.plane.so/symphony-development/browse/VGN-61#comment-17de3d7e-9078-4277-a80c-e3b4924fa676) governs VISION-11 and M-01 through M-04. Ordinary registered users keep My Voelgoed. The membership screen links to My voordele only after the provider confirms access. Never put a personalised link in a shared header.

## Publish premium content

1. Open **Posts → Add New** or **Posts → All Posts → Edit** for the original article. For a page, start in **Pages**. Use the **Require Membership** panel in the classic editor. Keep new content in draft while you prepare it.
2. Check every approved PMPro level. For example, if all Vriendinneklub tiers qualify, select **Brons**, **Silwer** and **Goud** for that programme. Selecting Brons alone does not grant access to members who hold only Silwer or Goud. The minimum level on a Member Perks offer does not set editorial permissions.
3. Check the article’s assigned categories and tags under **Posts → Categories** and **Posts → Tags**. Open each term’s **Edit** screen and inspect **Require Membership**. A match on the article **or** any restricted term grants access. A classic editor asterisk marks a category grant. Changing the term can affect every article assigned to it.
4. Save the draft, reopen it and confirm the checked levels. Use **Preview** to check the content. After approved publication, test the original permalink and **Nuut vir jou** with eligible and excluded viewers, including higher tiers, the other programme and a signed-out visitor. Editor preview alone cannot confirm member access. The portal lists the six newest eligible originals. It skips public, draft and password-protected items and respects PMPro denials.

**Change the audience.** Check the new levels, uncheck those that no longer qualify and choose **Update**. Reopen the article and repeat the audience checks. A broader term grant can still admit a level you removed.

**Clear direct restrictions.** Choose **None** or uncheck every level, then **Update**. A restricted category or tag can keep the article in the portal. Without any remaining restriction, a published article can become public and disappear from the premium list.

**Withdraw the article.** To take it offline, change its status to **Draft** and save. Check that the article has left the portal and that members can no longer open its original permalink. Broadcasts keep their existing publication rules.

## Publish a benefit

Open **Member Perks** and edit one perk. Set the approved dates, title, programme rules and claim limits. Select the programme by name. Choose any level, specific levels or the minimum level from that programme. Add a second rule on the same perk when both programmes qualify. Use the approved per-user scope for a shared single claim. Never duplicate the offer for a second programme.

| Existing target | Supported choice | What to check |
| --- | --- | --- |
| Woo product, including downloads | Free, percentage, fixed discount or fixed member price with Auto apply | Select the product and use the authorised value. The cart validates the actual saving. Woo retains download permissions and fulfilment. |
| Masteriyo course | One free course with Claim and enrol and Keep after claim | Use the claim button. Check course availability and existing access. Use the linked Woo product for a paid course discount. |
| Paid course with a reciprocal Woo product | Choose **Product**, select the existing linked Woo course product, choose the approved percentage or fixed discount and **Auto apply** | Verify the course points back to the same purchasable product. Leave the course relationship empty on this perk. The Woo cart applies the saving. Enrolment and lesson access remain separate. |
| Tickera ticket | One ticket with a verified Woo link, or the linked Woo product with ticket claims enabled | Use Add to cart and the approved free or discount terms. Check the bridge, product mapping and checkout support. The portal cannot issue a ticket. |

The isolated course-product check used a fictional current sale price of 80. The installed pricing logic returned 64 for 20 percent off and 65 for 15 off. A fixed member price of 80 produced no offer. A stock hold hid the product. These are test values only. No checkout or grant was exercised.

Clear obsolete targets when changing type. Publish or update once. The existing save process updates targeting. Check the provider notices on the same screen. Disabled features must stay off until separately approved. A product link does not prove a final price. The existing discount-basis selector does not establish a different calculation basis. Verify the approved cart result before release.

Check the same item under **Beskikbare voordele** with an eligible account and an excluded tier. Change its audience and recheck both. Pause or archive to withdraw. The provider checks eligibility and claim state again at redemption. Membership expiry removes the portal link and access once no programme remains. It does not revoke separately earned rights.

## Bricks handoff

The [page patches](../../site-code/dashboard/member-portal.json) target registered LocalWP only. They depend on the Member Perks portal code above [provider #36](https://github.com/Carpe-Diem-Media/voelgoed-member-perks/pull/36), [dashboard #154](https://github.com/Carpe-Diem-Media/vgnova/pull/154) and [returns #155](https://github.com/Carpe-Diem-Media/vgnova/pull/155). Verify the actual provider revision separately from the parent repository pin. This recipe is source only.

1. Before any separately approved change, verify the configured main 990 and programme pages 991 (Vriendinneklub) and 992 (Voelgoednetwerk), enabled mappings and provider privacy hooks. Preserve the saved 1156 link and returns. Exclude these private routes from shared caching. Check logged-out denial first.
2. Under PE-007 back up each page and compare its container children to **before**. Stop on drift, ID collisions or an unexpected loop. Remove only the existing current-user perks loop and its instance of component 17920d. Keep the shared component definition, wrapper 22f8c9, heading, intro and return link. Insert the supplied native nodes and set the container children to **after**. The sentinel post type leaves both lists empty without the provider. The shortcode uses the provider's claim actions instead of linking to nonpublic perk posts. Its supported limit is 50 available cards.
3. Read back each saved tree. Verify guest and nonmember denial, each programme alone, both together, partial withdrawal and final expiry. Check mobile and desktop links, focus, empty states, private responses, search, native sitemap and REST. Confirm an eligible original, an available benefit and an exhausted claim. Verify actual pricing and fulfilment separately with authorised fixtures.
4. On failure compare the current tree against the applied patch before restoring the exact backup. Stop on intervening edits. Disable public access to the routes before removing their provider protection.
