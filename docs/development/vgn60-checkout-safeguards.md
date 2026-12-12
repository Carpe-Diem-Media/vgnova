# VGN-60 checkout safeguards

## NATIVE CAPABILITY REVIEW

WooCommerce owns checkout validation, gateway selection and paid status (BIZ
C-02, C-03, C-05 and VISION-10). WordPress owns plugin activation and hooks.
Bricks, ACF and PMPro cannot establish that a Woo order was paid.

Deactivate Woo Order Test before a payment rehearsal. The installed 4.2
plugin completes an administrator's thank-you order without checking the
order's payment method, its paid state or the gateway enabled option.
Its separate administrator bypass also changes order payment requirements
and removes validation errors independently of the gateway setting.

Platform Core registers at plugins_loaded priority 20, after 4.2 has attached
its callbacks. Remove the seven named listeners for gateway registration,
payment, completion, validation and email suppression. Keep all other
listeners and the native paid and unpaid decisions. No database setting,
order status or gateway credential is changed. The dashboard regression
test checks these hooks with a second listener on each. Recheck the actual
callbacks on plugin upgrades.

## Local verification boundary

Use PE-007 for any separately authorised runtime work. Check that the official
Woo Paystack package matches SHA-256
`784bcff046ef9da815d60f30cbf2d18c9180a879f37e1ff12772056eec38e859`. Block incoming callbacks, outbound HTTP, mail, background
workers and webhooks before temporary activation. Verify PHP-FPM loads the
gateway and the native Checkout Blocks registration while checkout remains
disabled. Restore the original active plugin list and verify the protected
settings, order, queue and admin-note fingerprints before releasing ingress.

No payment proof follows from registration. A later sandbox purchase requires
separate authorisation, isolated test credentials and verified containment.
No production gateway, refund, entitlement or delivery is approved here.
