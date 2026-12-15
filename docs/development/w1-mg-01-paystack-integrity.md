# W1-MG-01 · One-off Paystack Redirect integrity

VGN-60 owns this boundary. VGN-59 owns customer identity. VGN-82 owns the future authenticated course-line snapshot and activation gate. No grants, account matching, payment backfill, public webhook, provider change or deployment are part of this PR. Preserve order 2726 as historical evidence.

## NATIVE CAPABILITY REVIEW

The [WordPress directory](https://wordpress.org/plugins/woo-paystack/#developers) lists Woo Paystack 5.9.0. Its changelog adds earlier-attempt recognition, signing secrets and Woo 11.3 compatibility. No newer maintained fix was identified there. See Paystack's [server verification](https://paystack.com/docs/payments/verify-payments/) and [webhook guidance](https://paystack.com/docs/payments/webhooks/).

Observed on 15 December 2026, against installed source only:

- Woo Paystack 5.9.0 registers the primary gateway at priority 99 in woo-paystack.php. Its class-wc-gateway-paystack.php saves the order/time reference before Redirect transport (1086–1154), retains only the latest 20 references (2070–2105), and has a private Verify method (2113). The browser handler (1371–1502) can adopt the returned reference. Underpayment or currency mismatch can reach on-hold and stock reduction, and overpayment can reach payment_complete. The webhook (1508–1673) checks signature and reference history but shares insufficient amount checks. No vendor filter between verification and these effects covers both handlers.
- WooCommerce 11.3.1 loads gateway classes through woocommerce_payment_gateways. LegacyRestApiStub loads them before WC API dispatch. The vendor constructor binds callbacks on the gateway instance. The adapter substitutes only the primary class, inheriting vendor settings, initialization, signature verification, authenticated Verify, processing and refunds. Woo Subscriptions 9.4.1 selects the subscriptions subclass. New one-off checkout excludes subscriptions, inline, split payments and saved-token charges. Scheduled renewals remain separate and unqualified. The ZAR scope assumes a single primary merchant. Do not enable custom gateway variants.
- The vendor Block reads the primary gateway directly. With an incompatible plugin version or absent lock API, omit the primary registration and its Block. Qualify vendor upgrades before enabling checkout.
- WordPress [pre_http_request](https://developer.wordpress.org/reference/hooks/pre_http_request/) can return early. Reject preempted responses. The [http_response](https://developer.wordpress.org/reference/hooks/http_response/) filter runs before the vendor consumes the response. Require the exact HTTPS operation, matching configured authorization, TLS verification and no redirects. Transport failures leave the attempt unresolved. The temporary rehearsal guard informed these checks. Its fixed identities, origin overrides, test-only activation and file state are absent.
- Woo pre_payment_complete is too late for direct on-hold effects. Woo's wc-stock-functions.php registers reduction on both payment_complete and on-hold. Bricks, ACF and frontend validation cannot enforce this boundary.

## Authority and lifecycle

Use Woo CRUD for protected order metadata (_vgpc_paystack_v1). Never store credentials. Bind the active credential pair with a site-keyed fingerprint, the explicit mode, Woo customer ID (zero for guest), order ID, exact ZAR minor units and sorted product lines (item ID, product, variation, quantity, total and tax). The merchant boundary is the account authorized by that credential pair. Rotation or site salt changes require review. No independent Paystack dashboard ID is inferred. The vendor reference identifies an attempt only after server-side issuance. Browser input is a lookup hint.

| State | Guard and permitted effect |
| --- | --- |
| No record | Pending or failed payable primary gateway order with no prior vendor references. Recheck under Woo lock before the vendor writes. Legacy references cannot bootstrap authority. |
| issued | Verify outgoing amount, currency, callback and persisted native reference. Persist and reread the snapshot before transport. An ambiguous initialization or verification keeps the reference outstanding. No second initialization. |
| issued with provider ID | Bind the first authoritative positive transaction ID. Nonfinal evidence permits only verification of the same attempt. Never infer payment from a return, webhook body, browser total or Woo status. |
| declined | Exact verified failed status only. A new, distinct vendor reference may be appended for the identical snapshot. Earlier references cannot overwrite the active one. |
| conflict | Mismatched evidence or changed order. Stop for manual reconciliation. No native paid, on-hold or stock path. |
| applying | Exact successful Verify result. Persist the claim before returning the verified response to native processing. A crash or partial save blocks automatic replay. |
| paid | Woo payment_complete with the matching transaction reference and persisted paid state. Identical confirmation exits successfully before repeating native effects. A conflicting confirmation is refused. |

OrderController::lock_order (StoreApi/Utilities/OrderController.php:197 onward) uses an atomic unique option claim, conditional lease renewal and owner-checked release. Use a zero wait, renew before writes and read back metadata. Confirm after network I/O under a fresh lock. The durable applying claim survives the 60-second lease. This coordinates participating Woo writers. It cannot serialize arbitrary database edits. Native classic checkout can delete and recreate item IDs during retry. Refuse changed lines rather than guessing equivalence. Keep VGN-82 capture and checkout-writer coordination separate.

For an uncertain outcome, keep the order isolated. Compare the stored history, native reference, provider account, authenticated Verify, order lines, paid timestamp, stock and notes. Reconfirm only the same issued reference when still eligible. Unmatched historical records, uncertain initialization without verifiable evidence, conflicts and interrupted applying claims need an operator decision. There is no automatic refund, forced status, expiry-based reset or new charge. Do not clear metadata to retry.

## Verification and remaining gates

Run php site-code/voelgoed-platform-core/tests/run-paystack-integrity-tests.php. The CI harness uses doubles for HTTP, Woo persistence and locking. Two processes contend on a shared persisted fixture. Pass an absolute installed woo-paystack directory as the first argument to load the two native 5.9.0 gateway classes instead of the CI gateway double. No WordPress bootstrap, real provider traffic or production data is needed.

Before runtime acceptance, verify assembled registration and order metadata in an isolated authorized Woo environment, native concurrent workers and lease recovery, transport errors, stock and checkout retries. No deployment or payment is authorized here. The webhook wrapper preserves native signature handling and applies the same verification gate. Wave 1C must independently qualify signed delivery, wrong mode, replay, browser/webhook races, delayed delivery, response codes and asynchronous reconciliation. Any future worker must re-enter authenticated verification with the same locked attempt and claim contract. No public route or new worker was added.
