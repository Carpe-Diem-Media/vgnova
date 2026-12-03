# VGN-81 guest-order bulk linking

## Native capability review

WordPress authentication and WooCommerce 11.3.0 email verification can prove control of the current account email. WooCommerce's priority-10 verification listener has a broader effect. It saves every matching unassigned guest order, can replace download permissions, and can fire provider order-save listeners. Explicit confirmation, password reset, and the privileged profile checkbox all reach that event. The deprecated helper delegates to the bulk writer. The installed legacy customer report is the other direct caller found in the installed PHP inventory.

Platform Core removes the exact writer at the start of the verification event, after registration and before the callback can fire. Native verification and other event listeners continue. Both WordPress legacy report load hooks deny requests containing the native link parameter before the report renderer runs. A WooCommerce filter also removes the corresponding row action. Only the specific WooCommerce prompt, verification email, and profile strings that promise historical linking are revised. No order query, provider fulfilment hook, Bricks template, ACF field, or account store is needed. The guard covers these installed entry points. The PHP function and deprecated wrapper remain callable by trusted code.

This slice applies the VGN-81 owner decision under I-01, I-02, C-03, VISION-10 and F-03. VGN-27 remains responsible for legacy provenance. VGN-82 governs independent rights and VGN-83 governs staff permissions.

## Source proof

Run the dashboard and canonical source checks. Separately, use PHP 8.5 to execute the installed-source probe with the registered hooks and in-memory users, meta, and orders. It loads the installed WordPress hook dispatcher and WooCommerce verification controllers, bulk linker and customer report without bootstrapping a site or connecting to a database.

```sh
php -d output_buffering=4096 site-code/runtime-tests/tests/vgn81-native-verification-source-probe.php "$installed_wp_root" "$PWD" unguarded
php -d output_buffering=4096 site-code/runtime-tests/tests/vgn81-native-verification-source-probe.php "$installed_wp_root" "$PWD" guarded
```

The unguarded mode demonstrates the native writes to eligible fixture orders. The guarded mode verifies current email, wrong-account refusal and replay, WooCommerce password reset, the administrator profile checkbox, refusal before rendering on both report load hooks, and preservation of an assigned order.

The current probe targets installed WooCommerce 11.3.1. Use the registered WordPress root and run both modes locally under PHP 8.5. The native GET prepares the confirmation template without verifying the account. The POST requires the native nonce, key and password. The probe checks template dispatch, rejected proof, one verification event, replay without repeated writes, reset recipient binding, and message replacements. It captures template dispatch without rendering the HTML and stubs the rate limiter and transient storage. Native throttling and configured HTML are covered by the [contained 11.3.1 runtime evidence](https://app.plane.so/symphony-development/browse/VGN-81#comment-f69e02e5-1efe-4e78-9a22-f4a2125ea3c8). The [11.3.0 runtime evidence](https://app.plane.so/symphony-development/browse/VGN-81#comment-d2e782d2-23ef-4fe8-b77a-e5679f704c03) and its probe remain available at commit `8b10bb9cb4a94a2c15c6936f384f7b83b36d18e5`. CI does not install WooCommerce or execute this installed-source probe.

## Later runtime proof and single-order prerequisites

After independent review, canonical publication and separate deployment/test authorization, establish PE-007 site-specific ingress and cron, Action Scheduler, mail, HTTP, CRM and webhook containment before any verification event. Capture protected ownership, rights and queues. Use two owned customers and one eligible unassigned, one ambiguous same-email, and one already-assigned order. Exercise native confirmation, wrong account, invalid/expired key, replay and the direct legacy report request. Verify no bulk order, download, course, membership or ticket changes, then remove exact fixtures and restore containment. Password reset and administrator confirmation are source-tested here and require separate runtime scope if tested live.

F-03.2B remains unavailable. The installed Store API already validates a guest's order key and billing email for reads. Reuse that native validation mechanism and current mailbox verification in any one-order claim. Require trusted original purchase provenance, confirmed payment, eligible Processing or Completed state, an unassigned order, eligible physical or ticket-only items, and absence of refunds, disputes, ambiguity or unresolved provider rights. Existing Woo metadata and a source label cannot distinguish every native purchase from an import. Establish a trusted provider receipt or payment/checkout provenance link before enabling self-service. Leave unknown or legacy records unresolved and keep authorized support recovery and its private audit separate.

A fresh owner read followed by `WC_Order::save()` is not atomic. HPOS ordinary saves update by order ID without an expected-current-owner predicate. Before enabling a write, prove a provider-supported conditional assignment or a transaction with a row-level ownership guard that coordinates other owner writes, reads authoritative state inside the guard and preserves native callbacks and provider side effects. A local PE-007 session or an application lock used only by the new claimant cannot exclude a concurrent administrator or provider write. Do not introduce a new registry or enable a positive claim until both provenance and the write boundary are verified.
