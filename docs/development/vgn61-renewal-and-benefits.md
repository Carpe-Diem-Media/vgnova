# VGN-61 · Renewal and benefit decisions

Draft for owner review. This document cannot change a subscription, publish an offer or grant access. The [membership policy](vgn61-membership-policy.md) records the approved catalogue amounts and existing access rules.

## NATIVE CAPABILITY REVIEW

WooCommerce Subscriptions stores the recurring agreement separately from the product listing. An edit to a variation affects new purchases. For existing members, use the subscription line and its billing period. The original recurring amount requires reliable signup evidence. The installed WCS method `WC_Subscription::get_total_initial_payment()` returns the parent order total, which may contain unrelated items or fees.

[WooCommerce’s batch update guide](https://woocommerce.com/document/automatewoo/examples/subscription-workflows/bulk-update-subscription-prices/) documents setting a product line price with AutomateWoo. That extension is absent locally. The documented fixed-price action alone does not establish an individual member’s original rate. The installed Paystack adapter declares amount-change support. Actual gateway processing remains untested. Member Perks excludes renewal carts, so a member discount cannot implement this adjustment. No new plugin, billing engine or scheduled job is proposed.

## Renewal review

Keep the approved sale price at signup and renewal unless the owner approves a distinct increase. Monthly and annual contracts use their own billing-period amount. Never multiply a monthly amount to infer an annual agreement.

Consider a member who joined at R100 and now pays R110. These examples use a hypothetical 10% increase.

| Calculation | Next price | Consequence |
| --- | ---: | --- |
| Add 10% of signup to the current price | R120 | Each equal increase adds the same rand amount. |
| Increase the current price by 10% | R121 | Each increase compounds. |
| Set the price to 110% of signup | R110 | Repeating the same target leaves the price unchanged. |

The proposed rule adds a percentage of the original signup rate once per approved increase. This keeps equal percentage increases predictable in rand terms. Apply it at the first eligible renewal on or after the effective date once notice is complete. The method, rate, dates and notice period still need approval.

Before any change, preview the programme, tier, billing period, original rate, current rate, proposed rate, difference, effective renewal and notice status. Use consistent tax treatment and round once to cents. Verify the member’s actual recurring agreement independently of the regular reference price. If a coupon, trial, proration, tier switch or migration obscures the original rate, set the case aside for review.

For a future approved run, use the following safeguards.

1. Include only active, eligible agreements. Set aside held, cancelled, pending-cancel, protected-rate, gifted and complimentary cases. Preserve the paid period and any existing renewal order.
2. Confirm the effective date, member notice or consent requirements, and any exclusions before approval. Leave past invoices, failed-payment retries and unrelated subscription lines unchanged.
3. Recheck the agreement, price and next renewal against the approved preview immediately before making a change. Skip changed records and prevent a second application of the same increase to the same line. Never silently reduce a price when applying a target.
4. Prove the stored amount, next renewal order and charged amount agree on a test gateway before rollout. Check coupon, tax, failed renewal and replay behaviour. A rollback of a future rate must never rewrite a settled payment.

## Proposed benefit thresholds

These are discussion points for F-54 and F-73. Each cell is the first eligible tier within that programme. Higher tiers inherit eligibility. “Unallocated” means the proposal includes no grant for that programme.

| Benefit | Vriendinneklub | Voelgoednetwerk | Proposed scope |
| --- | --- | --- | --- |
| Premium editorial | Brons | Brons | Selected premium articles. Keep free broadcasts and public articles open. |
| Mentorklas | Goud | Silwer | Curated collection. Confirm content, tier exceptions and resource rights individually. |
| Included courses | Goud | Silwer | Selected courses, one claim per shared course offer. Confirm retention at expiry. |
| Course discounts | Silwer | Brons | Selected paid courses outside included access. |
| Event ticket discounts | Silwer | Brons | Eligible event and ticket type only. |
| Free event tickets | Unallocated | Platinum | One ticket per selected offer and period, subject to inventory. |
| Physical product discounts | Silwer | Silwer | Selected products only. Exclude shipping. |
| Digital product discounts | Brons | Brons | Selected downloads. Preserve purchase-based access. |
| Exclusive offers | Brons | Brons | Programme-specific offers with eligibility checked at redemption. |

The proposed entry tiers focus on content and offers. Voelgoednetwerk includes learning and event savings earlier. Reserve scarce free tickets for a limited pilot until inventory and cost are known. None of the thresholds, discount amounts, participating items or exceptions are approved by this proposal.

Use a minimum-tier audience for inherited benefits. A dual member receives the best eligible discount once. A shared free offer uses one perk identity, a per-user limit of one and an explicit period. Approve each period, product list, amount and inventory limit before activation. Retain independently purchased access when membership ends.
