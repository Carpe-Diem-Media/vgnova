# VGN-60 · Guarded membership billing, offline only

VISION-10/11, C-03/05 and M-01–04B govern checkout and membership. VGN-59 owns account identity. VGN-61 owns access, including the [owner clarification of F-52/F-55](vgn61-membership-policy.md#decisions). This change grants no access and sets no retry schedule. It does not authorize activation or provider traffic.

## NATIVE CAPABILITY REVIEW

The [Woo Subscriptions gateway contract](https://woocommerce.com/document/subscriptions/develop/payment-gateway-integration/) assigns scheduling and renewal creation to Woo. Use the renewal order passed to the Paystack action. Woo observes payment completion or failure on that order. PMPro's Woo mapping identifies the membership. Bricks and ACF do not verify payment.

The [WordPress.org Woo Paystack 5.9.0 package](https://downloads.wordpress.org/plugin/woo-paystack.5.9.0.zip) matched the [W1-MG-01 digest](w1-mg-01-paystack-integrity.md). The subscriptions subclass at lines 63–167 reads copied tokens, completes on a charge response and can report transport errors as failure. Keep the guarded base class, its native reference history, Redirect and signed webhook. Use its protected channel selector for card-only signup. Do not register the vendor renewal callback.

## Boundaries

The adapter defaults off. Only the fictional suite defines `VGPC_PAYSTACK_MEMBERSHIPS` as true. Live mode is excluded. Support one positive ZAR monthly or annual membership variation, quantity one, with a signed-in purchaser and a matching automatic WCS agreement. Exclude legacy subscriptions, switches, resubscriptions, manual agreements, standalone card changes, mixed orders and multiple agreements. The one-off gateway still rejects subscription lines outside this binding.

At signup, [Paystack requires a reusable authorization and the original email](https://paystack.com/docs/payments/recurring-charges/). Commit a keyed fingerprint of that pair after authenticated Verify. Re-Verify the most recent paid card replacement, or the paid signup if there has been no replacement, before each new charge and use the returned pair in memory. Never use an edited billing address or copy a token to an order. This depends on the provider continuing to return that pair. A changed or unavailable pair stops charging.

An automatic renewal must be the latest order, pending while WCS holds the agreement. An earlier unresolved renewal blocks a new charge. Persist the renewal reference and snapshot before transport. Only exact Verify success can complete it. A verified decline marks it failed. A fresh attempt after a decline requires Woo to return that order to pending or an explicit WCS admin retry on the failed order. A declined signup uses the original Woo order-pay flow so WCS preserves the agreement and lines. A signed success webhook or repeated dispatch can reconcile an outstanding reference without recharging. No poller runs. A late failure without another dispatch needs staff reconciliation.

## Failed renewal in My Voelgoed

The owner approved future use of the recovery card on that subscription only, with clear consent and verified payment. Keep Manage, Pay and Cancel in native WCS. On guarded renewal order-pay requests, the adapter runs on `wp` at 19, before [Woo 11.4.2 pay_action](https://github.com/woocommerce/woocommerce/blob/11.4.2/plugins/woocommerce/includes/class-wc-form-handler.php#L817) at 20. It removes the WCS renewal cart redirect at `template_redirect` 100 for this request. Rebuilding the cart would replace protected lines. Both public WCS gateway filters leave ordinary order-pay alone. Do not advertise general payment method changes.

Woo checks the key, payer capability and form nonce. The additional unticked checkbox names the subscription and payment frequency. Its nonce binds the signed-in member to this renewal and its last attempt. The protected record retains the consenting user ID. Only verified success with a reusable card can make that attempt the source for future charges. WCS identifies the latest renewal by maximum order ID. Check all prior renewals for settled history and use the latest paid replacement on that agreement. Never fall back if its Verify evidence changes or is unavailable.

A scheduled dispatch during customer payment can only verify the outstanding reference. A new scheduled attempt invalidates the old form. An abandoned or uncertain redirect requires reconciliation before a fresh payment. Cancellation remains native, with no new scheduler or entitlement changes.

For a non-reusable signup or recovery, cancellation during charge, conflicting evidence or interrupted application, inspect the protected attempt and provider record under the W1-MG-01 reconciliation procedure. Do not automatically grant, retry, refund or clear history. Resolve outstanding attempts before disabling the integration.

## Evidence boundary

An optional third argument points to the public WooCommerce 11.4.2 `includes/class-wc-form-handler.php` linked above. With both vendor arguments present, this exercises the actual Woo POST handler, WCS gateway filters and cancellation handler with synthetic accounts, orders, nonces and session data. Public Core lacks the automatic retry manager. The suite simulates its pending transition and dispatch in both payment orders. It does not establish elapsed timing, browser behavior or live access changes.


Run `php site-code/voelgoed-platform-core/tests/run-paystack-integrity-tests.php` with no argument and again with the absolute path to the extracted, checksum-verified woo-paystack directory. Both use synthetic orders and HTTP. The second exercises the vendor constructor, Redirect, browser return and signed webhook. Pass the extracted [public Subscriptions Core](https://github.com/Automattic/woocommerce-subscriptions-core/tree/0795346299f189973e91811133eafea52b5c4f11) directory as the second argument to exercise the actual initial cart and admin retry methods. Relationships, storage and status transitions use fixtures. They do not qualify WCS 9.4.1, HPOS, provider behavior, retries or PMPro access on a site. Those need separate authorization. The owner requires immediate suspension on hold, no grace period, and restoration after confirmed payment. Keep WCS default retry rules. Enabling retries is a separate operational decision. Verify those access transitions and retry behavior before transactional acceptance.
