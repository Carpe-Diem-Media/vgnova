# Member portal and offer workflow

[VGN-61 owner clarification](https://app.plane.so/symphony-development/browse/VGN-61#comment-17de3d7e-9078-4277-a80c-e3b4924fa676) governs VISION-11 and M-01 through M-04. Ordinary registered users keep My Voelgoed. The membership screen links to My voordele only after the provider confirms access. Never put a personalised link in a shared header.

## Publish premium content

Edit the original WordPress post or page. Choose its authorised membership levels in PMPro and publish normally. Existing PMPro restrictions on assigned categories or tags also apply. Check the original permalink as a member and a nonmember. The six newest eligible items appear under **Nuut vir jou**. A public item, a draft, a password, an unrelated restriction or a final PMPro denial keeps the item out. Removing a restriction may make the original public. Check inherited term restrictions before changing visibility. Broadcasts keep their existing publication rules.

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
