# VGN-60 checkout account amendment

On 27 December 2026 the [owner's VGN-60 amendment](https://app.plane.so/symphony-development/browse/VGN-60#comment-64caabc4-8412-4c35-97ff-5c25c2027728) superseded the guest-ticket allowance in C-03 / F-58 and I-01 / F-113, including related references in the preserved [v0.2.16 requirements register](VGNOVA_BUSINESS_GRILLING_REQUIREMENTS_REGISTER_v0.2.16.md). The earlier [VGN-80 checkout decision](../../development/vgn80-checkout-account-requirement.md) remains a historical record. All other parts of those decisions remain in effect.

## Purchaser and attendee rules

- A physical-only basket may use guest checkout. Every checkout, including physical-only guest checkout, requires a valid billing email.
- The purchaser must have an account for tickets, digital products, courses, memberships and subscriptions. This includes Tickera ticket products configured for shipping or otherwise nonvirtual products. Any compatible basket containing one of these offerings requires a purchaser account.
- The purchaser may use native inline signup or log in to an existing account. Do not automatically link an order or identity to an account by email alone.
- Attendees do not need accounts. Valid emailed ticket links remain usable without login. The dashboard is available only to the signed-in owner.

Preserve stricter provider requirements and the C-02 / F-57 compatibility qualifier. Do not infer that all virtual products are digital or that all nonvirtual products are physical-only. Preserve the existing `ProductReaderFormat` contract and reader entitlement mapping. This amendment does not change ticket ownership, attendee identification rules, legacy identity migration, or other unresolved identity decisions.

VISION-10 and C-03 govern the customer journey. EV-03 keeps the purchaser distinct from attendees. The amendment records the target policy only. It does not establish that source, runtime or payment behavior has been changed or verified, and it grants no runtime or deployment authorization. See the [checkout workflow](../../development/vgn60-checkout-safeguards.md) for implementation and verification boundaries.
