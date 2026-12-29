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
