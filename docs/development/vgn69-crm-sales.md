# VGN-69 · Sales audiences and service messages

Use this worksheet to prepare **drafts only**. VISION-16 and I-03/F-115 give
FluentCRM the central contact and marketing role. The approved identity,
permission source and final trigger map remain open. No funnel, sync, import,
segment, message or change to an existing sender is authorized here.

## NATIVE CAPABILITY REVIEW

FluentCRM and FluentCampaign Pro 3.3.5 can separate purchase audiences through
native dynamic segments. Start there. An order trigger can create a contact
before a downstream condition runs. WordPress account links, Woo billing details,
Bricks pages and ACF product relationships cannot establish marketing consent.
Keep the existing Woo, Subscriptions, PMPro, Masteriyo and Tickera writers.
FluentSMTP transports mail and Fluent Forms can collect a separate opt-in.
Neither a successful form submission nor a mail handoff proves permission or delivery.

## Prepare the audiences

1. For each purpose record the product selection, intended recipient, verified
   contact link, permission source and withdrawal path, suppression checks,
   sender, exclusions, retry owner and retention decision. Leave an unknown
   entry on hold. Check existing automations, benchmarks, campaigns, provider
   emails, snippets and form integrations for the same purpose before adding a draft.
2. Use one verified contact per person across audiences. Compare the linked
   WordPress account and current verified address. Hold duplicates, mismatches,
   shared or unverified addresses and uncertain guest links for reconciliation.
   The Woo trigger prepares account data for registered buyers and uses the
   billing address for guests. Neither proves who attended or learned. Never
   merge contacts by purchase, membership number or address alone.
3. In **FluentCRM Pro → Dynamic Segments → Create Custom Segment**, prepare
   separate buyer segments for courses, event tickets, ordinary products and
   each programme's sales. For each use **WooCommerce → Purchased Products**
   with a positive selection of the relevant catalogue products. For a specific
   variation use **Purchased Product Variations → Purchased**. Check every
   product mapping, including bundles. If the Woo filters are disabled or
   history is incomplete, stop. Enabling commerce sync or importing buyers can
   create contacts, attach tags or lists and trigger other workflows. Do not
   enable it to populate a preview.
4. In each marketing group add **Contact Segment → Status → in → Subscribed**
   with AND. Repeat in every OR group. Require verified permission for this
   particular purpose and recheck withdrawals, bounces, complaints and other
   suppressions at dispatch. If the approved permission and exclusion checks
   cannot be represented and verified, keep the audience for analysis only.
   Pending, unsubscribed, suppressed and transactional-only contacts stay out.
   Preserve necessary service notices under the owning provider's rules.
5. For current membership use the [Perks programme guide](https://github.com/Carpe-Diem-Media/voelgoed-member-perks/blob/0b9186bfc1918eaa75583b2072098f89454cd979/docs/development/vgn61-programme-lifecycle.md#operator-workflow-for-separate-programme-audiences)
   only after its projection and fields are qualified. Use separate positive
   **Custom fields** filters for `vgmp_vriendinneklub_membership` and
   `vgmp_voelgoednetwerk_membership`. A dual member can match both. Missing
   means unknown. `inactive` includes people who never joined. Require verified
   previous membership and an actual end before considering a win-back.
6. Preview each group separately with fictional records in an approved test
   environment. Compare the intersection before combining audiences. For a
   shared promotion select one combined audience and verify one recipient per
   contact. Do not schedule overlapping campaigns for that purpose.

## Choose one owner for each message

| Event | Sender and recipient | Exclusions and checks |
| --- | --- | --- |
| Sale, dispatch or refund | Woo owns the buyer's order notices. Subscriptions owns recurring billing notices. | Keep CRM receipts off. A physical line can keep a mixed order processing after another item is fulfilled. Check the actual order and refunded quantities before any follow-up. |
| Membership | PMPro determines current access. Perks projects each programme separately. Reserve any service welcome for the approved membership sender. | Check PMPro notices, legacy welcome handlers and existing CRM funnels together. A renewal, resume or tier change is no evidence of first activation. A verified rejoin needs its own approved treatment. |
| Course | Woo owns the receipt. Masteriyo owns enrolment and learning events for the verified learner. | Follow [VGN-19 and the paid course guard](vgn82-paid-course-fulfilment.md). Preserve mixed-order Woo mail and the course-only activation and one-use receipt guard. Check Masteriyo student completed-order mail for overlap. Hold a second access email while VGN-19 is blocked. |
| Ticket | Woo owns the buyer receipt. Tickera and Bridge own ticket delivery to the configured recipient for each issued instance. | Verify download access, attendee fields, attendee email and attachment settings. Two tickets to one address can require two distinct deliveries. Never subscribe attendees or deduplicate tickets by buyer email. |
| Product follow-up | FluentCRM may address the verified, consenting buyer for an approved marketing purpose. | A purchase segment shows history. It cannot establish dispatch, current download rights, access or permission. Exclude cancelled and affected refunded items after reconciliation. |

## Inspect automation drafts before any rollout

In **Automations**, inspect the WooCommerce trigger **Order Completed**.
Use **Target Products** for one purpose and leave **Or Target Product Categories**
empty. The selectors are alternatives and leaving both empty matches any order.
The product test uses the parent product ID. Keep variant-specific actions on
hold unless the variant is verified. **Purchase Type → Any type of purchase**
includes repeat orders. **Only for first purchase** and **From second purchase**
count paid orders across the customer, regardless of the target product.

For a conditional step use **Current WooCommerce order → Products in Order**
and **Order Status** together. **WooCommerce → Purchased Products** can match
an earlier order. Require a resolvable source order because the native condition
can return the incoming result when the order is missing. Never use these
conditions as the only permission check.

- Do not also start the same flow on **New Order (Processing)** or **Order
  Status Changed**. **Order Refunded** checks the original order's products.
  A refund of a book can match the course on that order. Inspect the Woo
  refund child and affected lines. Hold ambiguous or pending outcomes. Never
  infer revoked enrolment, cancelled tickets or allowance restoration.
- Compare **Subscription activated**, **Renewal Payment Received**,
  **Renewal Payment Failed**, **WooCommerce Subscription Canceled** and
  **Renewal Subscription Expired** with PMPro **Membership Enrolled**,
  **Membership Level Canceled** and **Membership Level Expired**. Separate
  billing intent from current access. Pending cancellation can retain paid
  access. Recheck PMPro at actual expiry. Follow the [VGN-61 renewal decision](vgn61-membership-policy.md#decisions)
  for a failed renewal. Suspend only that subscription’s access on hold,
  with no extra window. Restore it after confirmed payment. This later
  decision clarifies the earlier M-04B grace wording. Hold recovery messages
  until the provider state and independent grants have been checked. Never use a renewal order as a
  first-sale welcome.
- Leave **Allow this event to restart the automation for the same contact**
  off. With an existing participation row this also skips a genuine second
  purchase. With restart on, the same order is skipped but another order can
  remove the previous participation before the late
  `fluentcrm_funnel_will_process_woocommerce_order_status_completed` filter.
  A refusal there cannot undo removal. Neither setting guarantees once per
  purchase. Keep per-order obligations with Woo. Check repeat purchases and
  out-of-order replays before approving any repeatable marketing journey.
- Leave **Run the automation actions even if the contact status is not subscribed**
  off. **Subscription Status** defaults to subscribed for a new contact.
  Pending can request a double opt-in invitation even for an unsubscribed
  contact. An existing contact retaining its status does not prevent entry.
  Keep these triggers unpublished until identity, purpose permission and
  suppression are proven **before** entry. A later branch cannot undo entry.

## Mixed-order rehearsal and release evidence

Use fictional buyer A with a membership, a course, two tickets and a book.
Expect four product matches on one buyer. Check learner authority separately
and ticket instances for A and B. B gains no marketing audience. Repeat
completion, then buy again with a new order. Refund only the book and verify
that course and ticket obligations survive. Repeat with withdrawn permission
and an ambiguous account. Expect no marketing or new permission and check
necessary service notices separately.

Run the [CLI probe](../../site-code/crm/tests/native-sales.php) from the repo
root with an absolute path to trusted local plugin source in `PLUGINS`.

```sh
bwrap --unshare-net --ro-bind / / --dev /dev --proc /proc --tmpfs /tmp \
  php -n site-code/crm/tests/native-sales.php "$PLUGINS"
```

It runs the installed Woo matcher, order conditions, completed trigger and
funnel processor with fictional orders and captured persistence, invitation
and sequence calls. It does not run WordPress or send mail. Before launch,
use a separately approved sink to verify actual contact state, audience
membership, service delivery, suppression, retries and failure handling.
Record redacted order and line references, purpose, provider event, recipient
role, attempt and sink outcome. Check the original provider log and sink before
retrying. Hold an uncertain handoff for review instead of replaying the order.
