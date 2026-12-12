# Phase 2 account and provider boundaries

VGN-59 covers BIZ I-01, I-02, I-04 and C-03. The guest, grant and staff decisions
are tracked in VGN-81, VGN-82 and VGN-83. This source candidate targets VISION-10
and the shared account. It changes no billing, enrolment or permission records.

## NATIVE CAPABILITY REVIEW

WordPress owns identity and authenticated requests. My Voelgoed page 1155
already binds the five provider summaries in Bricks. ACF and CRM have no role
in identifying customers. Retain native WooCommerce and WCS billing ownership,
PMPro eligibility, Masteriyo enrolment and progress, and Tickera ticket issuance.
A gift recipient can have a benefit independently of the purchaser's billing rights.

Masteriyo 3.5.2 UserCourseQuery defaults to any status. Its general
masteriyo_is_user_enrolled_in_course predicate accepts a nonempty status,
including inactive. On each card read use the same active published course IDs
as the native learner dashboard, including completed courses. Check the row
owner before projecting progress or links. A missing active-list API leaves
the card unavailable. No access decision writes to Masteriyo. The WCS gifting
filter can include a payer's subscription in a recipient's list. Keep the
existing exact subscription owner check before reading billing details.

## Policy and handoff

- Keep native team permissions. Do not grant cross-team support, billing,
  enrolment, refund or export privileges to implement this work.
- Only designated administrators with manage_options and object-level edit_user
  can change someone else's organiser scope. The organiser needs both
  vg_read_assigned_event_reports and a current assignment to a published event.
  See [administration and journal requirements](vgn83-organiser-report-access.md).
- An approved host can call register_attendance_action once on the configured
  administration instance with a trusted reader taking only the validated event ID.
  WordPress dispatches authenticated GET requests to admin-ajax.php with action
  vg_organiser_attendance, event and an _ajax_nonce created for
  vg_organiser_attendance_{event}. Only attendance_count can leave the service.
  Rejected authenticated requests return 403 and null. No unauthenticated handler
  is registered. No bootstrap call, live reader, role grant or journal provision
  is included. EventSales must supply the approved attendance definition and
  scoped reader under VGN-63 before enabling this action.
- [Guest safeguards](vgn81-guest-order-bulk-linking.md) retain mailbox
  verification without assigning orders. Woo 11.3.1 HPOS still lacks an
  established conditional owner write across all writers. Never infer an
  original purchase from email alone. Leave disputed records unassigned.
- [Course provenance](vgn82-course-purchase-provenance-contract.md) and the
  independent grant resolver remain separate from dashboard display. Retain
  access while any valid independent grant survives. A shared course row
  cannot identify the source of a purchase, redemption or gift. Do not hook
  a withdrawal to that row alone. Trusted payment evidence, frozen checkout
  attempts, redemption binding and coordination before Masteriyo writes are
  still needed for operational overlap and protected-content acceptance.

## Verification

Run the dashboard checks from voelgoed-platform-core with `./bin/check.sh`.
The source fixtures alternate the learner, payer, guest and learner through
the same Bricks tag provider. The organiser test runs the authenticated action
against the native administration fixture and a private temporary journal.
Run `./site-code/bin/check-source.sh` from the repository root. Follow VGN-81's
installed-source commands for the Woo confirmation and legacy report paths.
These are offline checks. Reuse the previously accepted [provider isolation](https://app.plane.so/symphony-development/browse/VGN-82#comment-363067f9-3a4d-4018-8940-ae3d8867b9f2)
and [HPOS projection](https://app.plane.so/symphony-development/browse/VGN-82#comment-cde6c9cd-cab4-4740-8e12-d77f0bfe7509)
evidence within its recorded scope. Download and ticket bearer credentials
are separate from dashboard ownership. After approved deployment, verify the
actual rendered summaries and protected routes using scoped synthetic identities.

## VGN-60 prerequisite

The official Woo Paystack 5.9.0 package has SHA-256
`784bcff046ef9da815d60f30cbf2d18c9180a879f37e1ff12772056eec38e859`.
Local preparation installs files only. Keep woo-paystack inactive and
unconfigured. Never use the PMPro gateway or Woo Order Test as proof of a
verified Woo payment. Activation registers callbacks even with payment disabled.
The next controlled test needs request and background containment, test-only
ZAR credentials and separate authorization. Recheck the installed directory
against the approved package and confirm no activation or settings drift before
any separately authorized removal under PE-007. Preserve the PMPro plugin.
