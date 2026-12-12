# VGN-61 · Renewal and benefit decisions

Owner decisions recorded 12 December 2026. Prices are preview-only. No rate change, benefit allocation, publication or access grant is authorised. The [membership policy](vgn61-membership-policy.md) records the approved catalogue amounts and existing access rules.

## NATIVE CAPABILITY REVIEW

WooCommerce Subscriptions stores the recurring agreement separately from the product listing. An edit to a variation affects new purchases. For existing members, use the subscription line and its billing period. Use the current recurring amount for that line. The signup amount is historical context. The installed WCS method `WC_Subscription::get_total_initial_payment()` returns the parent order total, which may contain unrelated items or fees.

[WooCommerce’s batch update guide](https://woocommerce.com/document/automatewoo/examples/subscription-workflows/bulk-update-subscription-prices/) documents setting a product line price with AutomateWoo. That extension is absent locally. A bulk update is outside this preview. The installed Paystack adapter declares amount-change support. Actual gateway processing remains untested. Member Perks excludes renewal carts, so a member discount cannot implement this adjustment. No new plugin, billing engine or scheduled job is proposed.

## Manual price previews

Keep existing rates unchanged. The owner decides whether and when to model an increase. No calendar, anniversary, renewal or monthly benefit cycle initiates a change.

1. Start with the current recurring membership amount for the selected monthly or annual agreement. Exclude signup fees, shipping and unrelated purchases. Never infer an annual rate by multiplying a monthly one.
2. For a positive percentage, multiply the current rate by one plus the percentage. Round the result to the nearest R10. The preview rounds halfway values up. A zero percentage leaves the current rate unchanged. Reject negative percentages and missing or invalid amounts.
3. Show the unrounded calculation, rounded amount, rand difference and effective percentage. Flag any lower result as **Review decrease** and keep the existing rate. An equal result means **No change**.
4. A later increase compounds from the rate actually in force. A previous preview does not establish a new rate.

For example, R94 at 10% gives R103.40, rounded to R100. The effective increase is 6.38%. R24 at 10% becomes R30, a 25% increase. Review those effective percentages before considering any change. The examples do not set a default increase.

Any future application requires separate approval of the affected agreements, rates, notice and effective dates. Set aside held, cancelled, pending-cancel, protected-rate, gifted and complimentary agreements. Verify coupons, taxes and changes of tier against the actual recurring line. Preserve settled payments, pending renewals and payment retries. Recheck the amount and eligibility before applying an approved change, prevent repeat application, and prove the next order and charge match on a test gateway.

## Programme planning

Vriendinneklub and Voelgoednetwerk have independent audiences, tier assignments and monthly selections. A person may hold both. The two matrices describe what each team can plan. An empty or unassigned threshold gives no access through the plan.

### Vriendinneklub

A community for women who enjoy content, events, personal growth and member benefits.

| Planning area | Examples to consider | Minimum tier |
| --- | --- | --- |
| Content and community | Premium articles and exclusive offers | Unassigned |
| Events | Free or discounted tickets to selected gatherings | Unassigned |
| Personal growth | Mentorklas, included courses and course discounts | Unassigned |
| Member benefits | Selected free products and physical or digital discounts | Unassigned |

Choose Brons, Silwer or Goud separately for each approved benefit. For example, a Silwer minimum includes Goud within Vriendinneklub.

### Voelgoednetwerk

A network for women in business, focused on professional connections, business skills and career development.

| Planning area | Examples to consider | Minimum tier |
| --- | --- | --- |
| Networking | Free or discounted tickets to selected networking events | Unassigned |
| Professional development | Mentorklas, included workshops or courses and course discounts | Unassigned |
| Business resources | Premium editorial, free products and physical or digital discounts | Unassigned |
| Member opportunities | Exclusive offers relevant to businesswomen | Unassigned |

Choose Brons, Silwer, Goud or Platinum separately for each approved benefit. A Silwer minimum includes Goud and Platinum within Voelgoednetwerk.

## Monthly dashboard workflow

- **Ongoing access.** PMPro owns the member’s active levels. Use its access controls for approved protected content and include every eligible higher tier. Keep free broadcasts and public articles open. Mentorklas tiers, exceptions and individual resource rights remain open under F-73.
- **Monthly selections.** Staff choose each programme’s offers manually in Member Perks. Record the actual item, minimum tier, start and end, terms, inventory and claim limit. Include free or discounted products, courses and tickets as appropriate. No offer automatically repeats next month.
- **Member dashboard.** Preview each programme separately, then a dual member. Check the eligible offer, its destination and expiry. Recheck eligibility at redemption. WooCommerce, Tickera and Masteriyo remain responsible for their respective fulfilment.
- **Overlap.** Use one perk identity for a shared free offer, one claim per member per defined period and the best eligible discount once. A monthly selection does not automatically reset an existing claim. Preserve independent purchases and rights when a perk expires.

The workbook models the two tier ladders independently. Changing a worksheet cannot change PMPro access, issue a ticket, publish a dashboard offer or create a payment.
