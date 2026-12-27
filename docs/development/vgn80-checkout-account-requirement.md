# VGN-80 checkout account requirement

> Historical decision and implementation record: the guest-ticket allowance below is superseded by the [VGN-60 checkout account amendment](../architecture/business-discovery/VGN60_CHECKOUT_ACCOUNT_AMENDMENT.md). Do not use the historical ticket-only rule as the current checkout policy. The record below remains unchanged for traceability.

C-03 allows guest checkout for physical goods and native ticket-only products. It requires an account for courses and ordinary WooCommerce downloadable products. A compatible basket inherits the requirement from any applicable item. WooCommerce still decides whether signup is available and whether an authenticated customer already satisfies the requirement.

## Native capability review

- **WordPress and WooCommerce.** Native accounts, cart product objects, the Checkout Block and Store API already provide this lifecycle. The site-wide guest option cannot express a per-basket rule. Platform Core extends WooCommerce's shared `woocommerce_checkout_registration_required` decision.
- **PMPro and WooCommerce Subscriptions.** Their installed filters run at priority 10. Platform Core runs at `PHP_INT_MAX` and returns an incoming true immediately. WooCommerce's native priority-0 setting overrides and the provider requirements remain part of the same decision.
- **Masteriyo.** The native Woo course types `mto_course` and `mto_course_recurring` require an account even when the product link is incomplete. Where a course uses a different Woo product type, the adapter reads the Woo product's `_masteriyo_course_id` and Masteriyo's course-owned `_wc_product_id`. Native cart variation objects supply the downloadable capability. A parent product can supply the course association.
- **Tickera.** The Woo bridge delivers ticket documents through its own ticket routes. Native ticket-only products need no special exemption from an ordinary Woo downloadable requirement. A product configured with an independent native download still requires an account.
- **Bricks and ACF.** This is a server-side Woo decision. It needs neither a template change nor a new field. VGN-64 retains reader-product and entitlement mapping.

An unresolved variation parent while Masteriyo is active or a failed reverse course lookup requires an account. The reverse lookup bypasses the query-result cache so WordPress cannot cache a failed read as a clean no-match. A successful no-match preserves the incoming decision.

The adapter adds a boolean requirement. It grants no course or digital rights and leaves checkout validation, compatibility, registration and email verification in WooCommerce and its providers.

## Bounded runtime proof after separate authorization

After independent review, merge and canonical publication, deploy through PE-007 and PE-008 only under a separately authorized runtime window. Verify the exact artifact, restore the temporary site containment afterward and remove only owned fixtures.

1. Repeat the eight VGN-80 cart rows. Compare the native Store API registration decision with the Checkout Block's `checkoutAllowsGuest` setting and record any provider compatibility rejection.
2. Use one required-account basket, an owned checkout draft and a disposable identity if needed. With signup enabled and `create_account=false`, observe WooCommerce creating the account in its Store API customer-processing step. In WooCommerce 11.3.0, use a fixture-scoped error at `woocommerce_checkout_validate_order_before_payment` on the Store API Checkout POST. The hook receives the order after native customer processing and before coupon holds, stock reservation, the order-processed action and payment. Verify the fixture-specific error and keep all writes within the fixture.
3. With signup disabled under scoped test configuration, submit the same unauthenticated required-account case and verify the native HTTP 403 `woocommerce_rest_guest_checkout_disabled` response before draft/customer processing. With the fixture user authenticated, verify the existing account is used and no second account is created. Apply the same pre-payment stop.
4. Confirm no stock, coupon, payment or fulfilment side effects escaped the fixtures, then check protected data, provider queues, cron, containment restoration, locks and release parity.

Cart admission and the Block's guest setting establish eligibility. The separate, stopped Store API checkout probes establish server-side account enforcement. The accepted login, intent, order-isolation and ownership-guard matrices remain reusable evidence.
