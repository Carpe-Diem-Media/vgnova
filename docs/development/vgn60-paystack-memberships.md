# VGN-60 · Guarded membership billing, offline only

VISION-10/11, C-03/05 and M-01–04B govern checkout and membership. VGN-59 owns account identity. VGN-61 owns access, including F-52/F-55 grace and cancellation policy. This change grants no access and sets no retry schedule. It does not authorize activation or provider traffic.

## NATIVE CAPABILITY REVIEW

The [Woo Subscriptions gateway contract](https://woocommerce.com/document/subscriptions/develop/payment-gateway-integration/) assigns scheduling and renewal creation to Woo. Use the renewal order passed to the Paystack action. Woo observes payment completion or failure on that order. PMPro's Woo mapping identifies the membership. Bricks and ACF do not verify payment.

The [WordPress.org Woo Paystack 5.9.0 package](https://downloads.wordpress.org/plugin/woo-paystack.5.9.0.zip) matched the [W1-MG-01 digest](w1-mg-01-paystack-integrity.md). The subscriptions subclass at lines 63–167 reads copied tokens, completes on a charge response and can report transport errors as failure. Keep the guarded base class, its native reference history, Redirect and signed webhook. Use its protected channel selector for card-only signup. Do not register the vendor renewal callback.

## Boundaries

The adapter defaults off. Only the fictional suite defines `VGPC_PAYSTACK_MEMBERSHIPS` as true. Live mode is excluded. Support one positive ZAR monthly or annual membership variation, quantity one, with a signed-in purchaser and a matching automatic WCS agreement. Exclude legacy subscriptions, switches, resubscriptions, manual payments, replacement cards, mixed orders and multiple agreements. The one-off gateway still rejects subscription lines outside this binding.

At signup, [Paystack requires a reusable authorization and the original email](https://paystack.com/docs/payments/recurring-charges/). Commit a keyed fingerprint of that pair after authenticated Verify. Re-Verify the same paid signup before each new charge and use the returned pair in memory. Never use an edited billing address or copy a token to an order. This depends on the provider continuing to return that pair. A changed or unavailable pair stops charging.

An automatic renewal must be the latest order, pending while WCS holds the agreement. An earlier unresolved renewal blocks a new charge. Persist the renewal reference and snapshot before transport. Only exact Verify success can complete it. A verified decline marks it failed. A fresh attempt requires Woo to return that order to pending. A signed success webhook or repeated dispatch can reconcile an outstanding reference without recharging. No poller runs. A late failure without another dispatch needs staff reconciliation.

For a non-reusable signup, cancellation during charge, conflicting evidence or interrupted application, inspect the protected attempt and provider record under the W1-MG-01 reconciliation procedure. Do not automatically grant, retry, refund or clear history. Resolve outstanding attempts before disabling the integration.

## Evidence boundary

Run `php site-code/voelgoed-platform-core/tests/run-paystack-integrity-tests.php` with no argument and again with the absolute path to the extracted, checksum-verified woo-paystack directory. Both use synthetic orders and HTTP. The second exercises the vendor constructor, Redirect, browser return and signed webhook. Public [Subscriptions Core](https://github.com/Automattic/woocommerce-subscriptions-core) informed the relationship, copy and status fixtures. They do not qualify WCS 9.4.1, HPOS, provider behavior, retries or PMPro access on a site. Those need separate authorization. Resolve failed-renewal grace and recovery policy before transactional acceptance.
