# VGN-60 / VGN-82 — first paid course fulfilment

VISION-10 and VISION-16, C-03, C-05, L-02 and I-03. Source only. Automatic fulfilment defaults to off.
No activation, production email or policy change is authorized here.

## Release scope

This candidate extracts the first-purchase path from local review revision `65b1362` onto main `376bb37`. It consolidates the relevant changes from #147, #148, #150, #151, #152, #153 and #156. Compare those drafts before merging any separately. #149's refund attribution and the separate multi-source grant decision remain outside this path. No draft is closed by this change.

The checkout and payment evidence guards register independently of the fulfilment switch. The earlier [provenance contract](vgn82-course-purchase-provenance-contract.md) describes the original standalone helper. This integration captures configured course lines at submission. Do not configure offerings before rollout. The switch controls the worker, native writer coordination, course access checks and receipt hold and release.

The [checkout account amendment](../architecture/business-discovery/VGN60_CHECKOUT_ACCOUNT_AMENDMENT.md) from #166 still applies. Woo can create and authenticate the purchaser during classic or Blocks checkout. The new account must match the authenticated user and saved order owner. Email alone cannot establish ownership. Ticket purchaser rules and physical-only guest checkout remain unchanged.

## NATIVE CAPABILITY REVIEW

- WooCommerce HPOS owns the order and refund child. Woo Paystack verifies the return and signed webhook. Platform Core checks the issued attempt and exact paid snapshot. A paid status alone cannot authorize access.
- Masteriyo owns curriculum, enrolment and lesson permission. Its ordinary Woo callbacks cannot attest to the frozen paid line. The adapter guards those callbacks and uses the native model for a first insert only.
- WordPress single-event cron runs outside the purchaser session. The Woo Action Scheduler async runner can forward cookies. Lesson inspection requires an anonymous worker without cookies. Bricks and ACF have no payment or grant role.
- Woo owns the processing or completed receipt. Course-only orders need a verified activation and a durable one-use claim before handoff. Mixed orders retain Woo mail.

## Before any separate activation

Keep VGPC_PAID_COURSE_FULFILMENT undefined or false. A separately reviewed rollout must establish HPOS, the protected order store, the native unique learner/course/type index, a single MySQL connection supporting named locks, anonymous WP-Cron execution, and the reviewed Woo, Masteriyo and email callbacks on every writer. Verify existing managed orders and pending notifications before changing the flag. Do not toggle it mid-purchase. Disabling it also removes the native writer and receipt guards.

The opt-in requires boolean true. The verified paid hook schedules the order ID. The job reloads the purchaser and latest paid attempt, checks refund children under the order lease and connection lock, and selects a published protected text lesson from each frozen course. It suppresses the native start notification during creation and promotion and refuses unknown enrolment listeners. The native insert is inactive. Promotion requires readback of the exact row ID, learner, course, activation marker and UTC start. An interrupted inactive insert stays inactive for review. Existing independent enrolments require review. A separate native order or bundle targeting a marked learner and course stops its Masteriyo writer for review before that row can be changed. Other Woo order processing continues. An interrupted insert can be confirmed only from its own marker and UTC start. For these offerings keep Masteriyo’s separate, mutable enrolment expiry disabled throughout the term. The worker refuses a conflicting setting. At the native course-start check a marked row requires the same beneficiary, course, intent, enrolment and UTC start. Its purchased duration ends at the first excluded second. Pending access is restricted to the worker’s proof. Unmarked rows retain native decisions. No refund reversal or repeat-purchase policy is introduced.

## Recovery

Check the Woo log source vgpc-course and protected order state. A busy order or refund lock gets one deferred retry. If scheduling failed or payment persisted before dispatch, an authorized operator can use **Check paid course fulfilment** on the Woo order. This queues the same checks. It cannot mark payment, replace an independent row or force an email. Investigate missing or ambiguous writes before intervention. A claimed receipt stays held even after a transport error. Accepted means local handoff. Delivery requires separate evidence.

## Offline evidence

Run site-code/bin/check-source.sh on the committed candidate. The Paystack integrity script also accepts the local Woo Paystack 5.9.0 plugin directory as its first argument. This executes the installed return and signed webhook handlers with synthetic HTTP input and responses in CLI. Run course-installed-bundle.php with the Masteriyo plugin and WordPress wp-includes directories to check both bundle refund outcomes and WordPress dispatcher cleanup. Hook, cron, order, database, lesson and mail fixtures exercise application control flow. Live scheduling, real concurrent database sessions, add-on compatibility and delivery require separate qualification.
