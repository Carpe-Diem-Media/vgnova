# Native Woo recommendations · VGN-65 and VGN-86

These are proposed changes for the existing Single Product template 124 and Cart 72.
The foundation and checkout snapshots remain the historical baselines. Preview each
change locally from the repository root.

```sh
node site-code/featured/preview.mjs 124
node site-code/featured/preview.mjs 72
```

## Native capability review

Use **Product data → Linked Products** in WooCommerce. Select up-sells for the
product page and cross-sells for the cart. Leave either list empty to omit that
offer. The eligibility snippet in this draft filters these suggestions. Woo
controls ordering and the final purchase checks. No article, campaign, category
or customer record needs an edit for these placements.

## Application after separate approval

1. Under PE-007, compare the current trees and catalog with the reviewed
   baselines and preserve a recoverable copy. Stop on drift. The existing
   template restoration writer only accepts its own earlier change. Do not
   expand its allowlist or import a whole preview over current controls.
2. In Bricks 2.5, insert **Product up/cross-sells** as a root sibling immediately
   after Product information (`v86bos`). Use [these settings](product-124-upsells.json).
   The section has its own conditions, so placing the element inside it can
   hide valid offers. Keep the heading in the native element. Woo renders
   the H2 only when products qualify. An empty Bricks wrapper may remain.
3. In Cart 72, replace just the cross-sells Product Collection under Filled Cart
   → Cart Items with [the native Cart Cross-Sells block](cart-72-cross-sells.html).
   Use the block editor's code view and confirm the editor accepts both nested
   blocks before saving. WooCommerce 11.3.1 hides them from the inserter.
   Keep the native products child and its three-card limit. Converting it back
   to a Product Collection would return to server-rendered recommendations.
   Native cards follow the cart store and use its order, prices and controls.
4. Apply the matching Cart frontend catalog delta for the image link
   (`Link to %s`). Verify the Afrikaans text and product name in the accessibility
   tree. Leave Checkout, shipping, payment, stock and entitlement settings alone.
5. In FluentSnippets, scope [the mobile adjustment](../fluent-snippets/vg-cart-cross-sells.css)
   to the Cart frontend after Woo styles. Woo 11.3.1 sets cards to 100% width
   at 480px but retains its 5% desktop column padding. The products child has
   no control for this padding. The adjustment removes only that extra gutter.

To roll back, disable the mobile adjustment, remove the inserted element and
restore the previous block and catalog from the verified copies.

## Release checks

Verify the candidate eligibility snippet, especially the cart getter on direct
and batched Store API actions. Check a populated cart, a changed line, removal,
an empty cart and restoration without reloading. With all offers owned or
unavailable, verify that no heading or actionable card remains. Check pricing,
focus order and wrapping on phone and desktop, including long product names.

Signed-in PHP output must request private no-store. Verify the delivered headers
and cache bypass for HTML, fragments and outer batch responses in both viewer
orders before activation. An upstream cache hit can precede WordPress. The
guarded CLI and isolated DOM checks cannot establish shared-cache isolation,
editor round trips, visual layout or full Cart hydration.
