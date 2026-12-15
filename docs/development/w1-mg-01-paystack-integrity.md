# W1-MG-01 · One-off Paystack Redirect integrity

VGN-60 owns this boundary. VGN-59 owns customer identity. VGN-82 owns the future authenticated course-line snapshot and activation gate. No grants, account matching, payment backfill, public webhook, provider change or deployment are part of this PR. Preserve order 2726 as historical evidence.

## NATIVE CAPABILITY REVIEW

The [WordPress directory](https://wordpress.org/plugins/woo-paystack/#developers) lists Woo Paystack 5.9.0. Its changelog adds earlier-attempt recognition, signing secrets and Woo 11.3 compatibility. No newer maintained fix was identified there. See Paystack's [server verification](https://paystack.com/docs/payments/verify-payments/) and [webhook guidance](https://paystack.com/docs/payments/webhooks/).

Observed on 15 December 2026, against installed source only:

- Woo Paystack 5.9.0 registers the primary gateway at priority 99 in woo-paystack.php. Its class-wc-gateway-paystack.php saves the order/time reference before Redirect transport (1086–1154), retains only the latest 20 references (2070–2105), and has a private Verify method (2113). The browser handler (1371–1502) can adopt the returned reference. Underpayment or currency mismatch can reach on-hold and stock reduction, and overpayment can reach payment_complete. The webhook (1508–1673) checks signature and reference history but shares insufficient amount checks. No vendor filter between verification and these effects covers both handlers.
- WooCommerce 11.3.1 loads gateway classes through woocommerce_payment_gateways. LegacyRestApiStub loads them before WC API dispatch. The vendor constructor binds callbacks on the gateway instance. The adapter substitutes only the primary class, inheriting vendor settings, initialization, signature verification, authenticated Verify, processing and refunds. With Woo Subscriptions 9.4.1 present, the vendor selects its subscriptions subclass. Its constructor registers a scheduled payment callback. The adapter extends the base gateway directly to avoid that callback and the inherited trial and renewal processors. It advertises only products and native refunds, disables card storage and token processing, removes the inline receipt handler and rejects subscription orders, split payments and saved-card requests. Refund execution and subscription billing remain outside this work. The ZAR scope assumes a single primary merchant. Do not enable custom gateway variants.
- The vendor Block reads the primary gateway directly. With an incompatible plugin version or absent lock API, omit the primary registration and its Block. Qualify vendor upgrades before enabling checkout.
- WordPress [pre_http_request](https://developer.wordpress.org/reference/hooks/pre_http_request/) can return early. Reject preempted responses. The [http_response](https://developer.wordpress.org/reference/hooks/http_response/) filter runs before the vendor consumes the response. Require the exact HTTPS operation, matching configured authorization, TLS verification and no redirects. Transport failures leave the attempt unresolved. The temporary rehearsal guard informed these checks. Its fixed identities, origin overrides, test-only activation and file state are absent.
- Woo pre_payment_complete is too late for direct on-hold effects. Woo's wc-stock-functions.php registers reduction on both payment_complete and on-hold. Bricks, ACF and frontend validation cannot enforce this boundary.

### HPOS payment history (W1-MG-01B.1)

In WooCommerce 11.3.1, WC_Data::save_meta_data() calls add_meta, update_meta or delete_meta directly. OrdersTableDataStore persists the row before after_meta_change optionally saves the order. Neither the order save hook nor the metadata actions can prevent that first write. The order data store filter selects a small subclass of the standard HPOS store. It checks the requested key and the stored row by ID before delegating to Woo. Only PaystackAttempt can authorize one exact change under the order lease. A stale first insert must still find no history. The same row remains authoritative after payment. No additional storage is needed.

This integration depends on Woo's internal HPOS store and its initialization contract. Requalify it on Woo upgrades. Other stores remain untouched and cannot issue attempts. The offline suite disables the optional follow-up save for metadata checks and compares row identity, history and the native reference from another PHP process.

## Authority and lifecycle

Use Woo CRUD for protected order metadata (_vgpc_paystack_v1). Never store credentials. Bind the active credential pair with a site-keyed fingerprint, the explicit mode, Woo customer ID (zero for guest), order ID, exact ZAR minor units and sorted product lines (item ID, product, variation, quantity, total and tax). The merchant boundary is the account authorized by that credential pair. Rotation or site salt changes require review. No independent Paystack dashboard ID is inferred. The vendor reference identifies an attempt only after server-side issuance. Browser input is a lookup hint.

| State | Guard and permitted effect |
| --- | --- |
| No record | Pending or failed payable primary gateway order with no prior vendor references. Recheck under Woo lock before the vendor writes. Legacy references cannot bootstrap authority. |
| issued | Verify outgoing amount, currency, callback and persisted native reference. Persist and reread the snapshot before transport. An ambiguous initialization or verification keeps the reference outstanding. No second initialization. |
| issued with provider ID | Bind the first authoritative positive transaction ID. Nonfinal evidence permits only verification of the same attempt. Never infer payment from a return, webhook body, browser total or Woo status. |
| rejected | Only a bound initialization HTTP 400 with false status, validation_error, no data and an allowlisted invalid_email or invalid_params code. Preserve the code and reference. Other errors, duplicate references and malformed replies stay unresolved. |
| declined | Exact verified failed status only. A new, distinct vendor reference may be appended for the identical snapshot. Earlier references cannot overwrite the active one. |
| conflict | Mismatched evidence or changed order. Stop for manual reconciliation. No native paid, on-hold or stock path. |
| applying | Exact successful Verify result. Persist the claim before returning the verified response to native processing. A crash or partial save blocks automatic replay. |
| paid | Woo payment_complete with the matching transaction reference and persisted paid state. Identical browser confirmation redirects through Woo’s existing order return URL only for the issuing Woo session or a user with view_order permission. Otherwise return 403. A verified duplicate webhook receives HTTP 200 without a redirect. A conflicting confirmation is refused. |

## Ownership through completion

WooCommerce 11.3.1 OrderController::lock_order uses a unique option row, a 60-second lease, conditional renewal and owner-checked release. Classic checkout locks before resuming an order. Store API checkout locks before processing. Reacquire after provider I/O and renew around attempt persistence, at pre-payment, before the order save, before native processing/completed status and payment effects, and at final readback. A losing worker stops. The applying record survives lease expiry. Only the request that wrote and reread that claim can complete it. A new lock holder cannot resume an interrupted claim.

While unresolved, protect Woo order saves, product-item CRUD, bulk item removal and payment completion. This includes classic checkout line recreation, Store API cart synchronization and order-pay gateway changes. Refuse changes before the data store writes. Woo can catch an Exception in save() and continue to status callbacks, so a denied write terminates the request with 409. HPOS OrdersTableDataStore::after_meta_change can save date_modified recursively. Only the same object with timestamp-only changes under the current lease may do that during attempt persistence. Native stock metadata remains Woo-owned. Subsequent normal fulfilment stays with Woo. Direct SQL and extensions that skip Woo CRUD are outside this guarantee.

## Controlled recovery

- For a [validation rejection](https://paystack.com/docs/api/errors/) or an authenticated failed transaction, preserve the original entry. After reviewing the reason, correct only eligible input such as the billing email. An explicit new order-pay submission may append a distinct reference on the same unpaid snapshot. Never retry automatically or rebuild the lines.
- For timeout, uncertain initialization or nonfinal verification, keep the existing reference outstanding. Compare the merchant account, native reference, immutable snapshot and authenticated provider record. Only the same issued reference may proceed through Verify. If no authoritative result is available, leave the attempt isolated.
- For conflicts or interrupted applying, including a paid order without a final claim, stop. Inspect transaction, paid date, line IDs, stock reduction markers, notes and downstream effects before any separately approved repair. Do not reset the lease to recover a payment, clear history, force status, retry a charge or refund automatically. A changed credential pair or site salt requires reconciliation.

## Verification and remaining gates

The approved Woo Paystack 5.9.0 ZIP has SHA256 `784bcff046ef9da815d60f30cbf2d18c9180a879f37e1ff12772056eec38e859`. All 78 file paths and bytes matched both the installation and isolated copy. The native test pins the registration, gateway, subscriptions and Block files individually.

1. Run `php site-code/voelgoed-platform-core/tests/run-paystack-integrity-tests.php` for CI. Pass the absolute woo-paystack plugin directory to exercise its actual constructor, initialization and browser return with offline HTTP fixtures.
2. For `run-paystack-native.php`, use a fresh private `/tmp/vg134.XXXXXXXX/wp` WordPress installation at `http://vg134.invalid`. Use only a disposable MySQL 8.4 instance with networking disabled, sibling test.sock, DB_HOST localhost followed by a colon and the absolute socket path, database vg134_test, ZAR and HPOS enabled. Disable WP cron, block external HTTP, short-circuit pre_http_request with WP_Error and pre_wp_mail with __return_true, and disable the async action runner. Install only the three qualified commerce plugins. No merchant settings or project data are needed.
3. Pass that WordPress root as the script’s only argument. It exercises Woo registration, Block capabilities, HPOS retry history, unrelated orders, protected writers and actual native stock changes. It advances only the fixture lock expiry and uses a separate PHP process for takeover. A second test interrupts processing after the paid save. Two synchronized workers contend for another order. One completes and stock moves from 10 to 8. No provider request runs. This local suite requires the installed plugins and is separate from hosted CI.

Separate runtime acceptance must verify assembled registration, guest session return, configured order storage, checkout retries and transport failures on the approved target. Wave 1C retains signed delivery, replay, browser/webhook races, delays and asynchronous reconciliation. Any worker must use authenticated verification and the same ownership checks. VGN-82 still owns course provenance. No public route or worker was added.
