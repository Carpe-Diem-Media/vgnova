# VGN-63 · Ticket history and download eligibility

[Plane VGN-63](https://app.plane.so/symphony-development/browse/VGN-63) covers EV-01–05. This change is limited to the private My Voelgoed ticket reader. It preserves the [VGN-82 ownership and discovery checks](vgn82-hpos-ticket-discovery.md).

## NATIVE CAPABILITY REVIEW

| Owner | Evidence and implementation |
| --- | --- |
| WordPress and Tickera 3.6.0.9 | Better Events stores local date text without conversion. The editorial clock is Africa/Johannesburg, as on VGN-58 Person cards. The local WordPress timezone is UTC. Parse unzoned values and display dates in Johannesburg. Explicit offsets and Unix timestamps retain their instant. |
| WooCommerce 11.3.1 and Bridge 1.8.0 | Woo HPOS owns orders. The dashboard already checks the persisted purchaser and published Tickera child, parent and event. The Bridge download predicate can admit cash on delivery regardless of status when configured. Its PDF handler admits Completed and eligible Processing orders. Require the intersection before generating the link. |
| Standalone Tickera | The order history query returns native posts. The raw link helper builds a URL without the handler's order check. Require the native paid order status. A published child alone cannot authorise a link. |
| Bricks, ACF Pro and Member Perks | Existing private dashboard data supplies both PDF and QR actions. No template, ACF field or membership rule needs to change. The QR action opens the same PDF. |
| External providers | No connector or new event identity. Keep Fast Check-in evidence distinct from ticket issuance and EventSales reporting. MSC direct reservations stay external. Woo VIP payment, staff booking confirmation and MSC documents remain separate. |

## Verification

Run `(cd voelgoed-platform-core && ./bin/check.sh)` with PHP 8.5. The synthetic fixtures exercise the following transitions without creating orders or tickets.

- A 00:30 Johannesburg start falls at 22:30 UTC on the previous day. Reading it as UTC moved the upcoming/past boundary by 7,200 seconds. Both the unzoned value and an explicit UTC instant must display the Johannesburg date.
- If a ticket instance remains published through a reversal, keep its row and order action. Bridge can trash associated tickets on cancellation. Trashed instances disappear from the ticket list and WooCommerce retains the order history separately. These status fixtures hold the child published to test the action guard independently. A permissive Bridge response cannot expose a cancelled, failed, held or refunded order's PDF or QR link. A Bridge veto still suppresses processing downloads.
- In standalone mode, switch a paid order through refunded, cancelled, fraud and received states and back to paid. Only the two paid reads request a URL. Ticket identity and purchaser checks precede URL generation.

The 2026-12-12 anonymous local checks confirmed HPOS with compatibility sync off, Bridge active, cash on delivery disabled, and its processing override disabled. The permissive case is synthetic. The ordinary WordPress bootstrap exposed the Bridge predicate. WP-CLI did not expose the global instance, so CLI alone cannot prove dashboard rendering. Owner fields are enabled and the owner email field is off. No attendee email was inspected or required.

## Remaining acceptance

Order history describes the purchaser's record. A download action proves neither settlement nor admission. An order-level refund cannot identify an individual seat in a partially refunded group booking. Keep the native ticket instance and verified order-line mapping for that decision. Do not guess from email, order totals or product alone.

Under separate fixture approval, verify issuance and retries, per-line reversals, conditional attendee requirements, seating, transfers, admission and offline conflicts against the providers. Include a buyer distinct from the attendee and an unrelated account. Do not invoke the mutating attendance getter during read-only checks. Restrict organisers to assigned-event aggregates. Keep external contracts, migration and global timezone changes separate. Revert the source change to roll back. There is no data migration.

## Shared ticket refunds · disabled source guard

VGN-63 / VGN-60 / VGN-61, EV-02–05 and M-03B. The 31 December offline run on e410326 with Perks 6becd35 cancelled a sibling after a quantity-one credit. A later status change republished the intended ticket. The same quantity with a small partial credit cancelled another sibling.

### NATIVE CAPABILITY REVIEW

WooCommerce 11.4.2 supplies an order item, quantity and amount. Bridge 1.8.2 takes the absolute integer quantity, skips zero and chooses published Tickera 4.0.0.1 instances on that item, preferring empty check-in history. The refund screen and Bridge handler offer no individual selector. WordPress already stores the ticket parent, status and item ID. Bricks, ACF and Perks do not choose the native refund target.

Platform Core does not load or register TicketRefundGuard. If separately enabled, it rejects a new refund containing a nonzero quantity on a shared ticket line, including a whole-line quantity or a mixed request. It never rewrites quantities or processes part of a rejected request. A zero-quantity financial adjustment does not trigger Bridge’s quantity cancellation. Single-ticket and unrelated lines retain their native handling.

Woo adds each provisional product under a temporary key before saving during tax and total calculations. Read the original item from `_refunded_item_id`. The pre-save check protects those writes. Woo catches save exceptions, so the create hook checks again before gateway and stock processing.

Existing refund edits, deletion and order status changes remain outside this guard. Woo can change the order status when a credit exhausts the balance, even without a quantity. Bridge can republish trashed tickets without `_tc_refunded` and can restore marked tickets on refund deletion. Do not rely on trash as durable cancellation. The guard neither chooses a seat nor establishes settlement, cancellation or allowance restoration. Perks holds ambiguous shared allocations, including zero-quantity lines, for review.

Run `php site-code/voelgoed-platform-core/tests/run-ticket-refund-guard-tests.php` for synthetic hook checks. Native lifecycle qualification and any activation require separate approval. At activation, register the guard before CourseRefundLock at the same pre-save priority so rejected mixed orders never acquire the course lock.
