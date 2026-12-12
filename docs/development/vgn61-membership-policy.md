# VGN-61 · Membership policy and release evidence

Source review, 12 December 2026. [VGN-61](https://app.plane.so/symphony-development/browse/VGN-61) covers F-05. The owner clarified F-53–55 for this draft. F-03/04 payment evidence, release selection, staging and sign-off remain separate. No change to the active site or plugin pin.

## Decisions

- One person may hold both programmes. Higher tiers inherit eligibility within their own programme. Neither cadence nor the other programme changes rank. A higher tier does not grant extra levels, discounts or claims.
- Use the best eligible membership saving once. Give competing membership offers the same priority and price basis. Member Perks chooses priority before saving. With equal priorities the 20% offer beat 10% on a R100 fixture in both input orders. A higher priority on 10% reversed that result. Check these settings before enabling offers.
- Use one shared perk record for the same free offer across programmes, both audiences, scope `per_user`, limit one per offer period. ClaimService keys that scope by user, perk and period. Duplicating records or using programme quotas defeats the shared limit. Agree period boundaries for each offer before activation.
- Ordinary cancellation stops renewal. Keep access through the paid period while pending cancellation. At term end remove only the expired source. A failed initial payment grants nothing.
- On a failed renewal, suspend that subscription's access on hold. Restore it after confirmed payment. There is no extra access window during recovery. Keep Woo Subscriptions' default retry rules. The [retry system](https://woocommerce.com/document/subscriptions/failed-payment-retry/) is disabled locally. Enabling it is a separate operational decision. If enabled and eligible, the default intervals are 12h, 12h, 24h, 48h and 72h.
- In every transition preserve independent purchases, gifts, complimentary grants and the other programme. A gift belongs to its recipient. Do not infer access from a payer or email match. Gift redemption, expiry, comp authority, switching, refunds, disputes and administrative exceptions still need explicit rules.

## NATIVE CAPABILITY REVIEW

WordPress owns account identity. PMPro groups and levels represent access. Its Woo bridge maps the parent product to a level. WCS owns recurring billing and Woo variations own the offer price. PMPro direct signup is disabled for all seven mapped levels. ACF-backed Member Perks mappings supply the ranks. Bricks consumes eligible results without authorising access or storing prices.

The installed PMPro Woo bridge listens for on-hold, cancellation, expiry and prepaid-term end. Its check includes active and pending-cancel subscriptions. It can remove a level without proving whether a separate non-subscription grant still requires it. Verify same-level overlaps before enabling paid access. The [profile refresh fix](https://github.com/Carpe-Diem-Media/voelgoed-member-perks/pull/34) invalidates stale request data after PMPro changes. It cannot protect a grant removed upstream.

### Local catalogue observations

All seven parents are drafts. Each has one monthly and one annual variation. Amounts are ZAR, shown as Woo active price / WCS recurring API value. These are diagnostic values, not approved prices or evidence of an amount charged.

| Programme | Tier | Rank | PMPro | Parent | Monthly | Annual |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| Vriendinneklub | Brons | 10 | 15 | 905 | 24 / 39 | 240 / 390 |
| Vriendinneklub | Silwer | 20 | 16 | 908 | 39 / 59 | 390 / 590 |
| Vriendinneklub | Goud | 30 | 17 | 911 | 79 / 99 | 790 / 990 |
| Voelgoednetwerk | Brons | 10 | 18 | 914 | 74 / 94 | 740 / 940 |
| Voelgoednetwerk | Silwer | 20 | 19 | 917 | 144 / 194 | 1440 / 1940 |
| Voelgoednetwerk | Goud | 30 | 20 | 920 | 224 / 299 | 2240 / 2990 |
| Voelgoednetwerk | Platinum | 40 | 21 | 923 | 344 / 444 | 3440 / 4440 |

Run `wp-nova eval-file "$PWD/site-code/runtime-tools/vgn61-membership-prices.php"` from this checkout. The local read-only probe exits nonzero on mismatch. It checks the supplied mappings, not completeness of the programme catalogue. Reconcile the 14 differences using native variation settings after confirming the launch offer and renewal terms. Compare the approved amount against the displayed offer, checkout, stored subscription and renewal before publication. Do not override the price in a template.

### Benefit coverage

The local inventory has 15 published and five draft perks. Across both statuses there are 13 free, five percentage and two unspecified types. Hub and status cron are enabled. Woo discounts, subscription discounts, Blocks compatibility, course and ticket claims and notifications are off. Counts do not identify approved tier allocations.

| Capability | Existing provider and required proof |
| --- | --- |
| Premium editorial | PMPro level restrictions. Include higher eligible levels explicitly and test direct and listing access. |
| Mentorklas | Membership-only benefit. Test authorised access and denial of direct protected resources without a grant. |
| Free courses | Member Perks claim and Masteriyo enrolment. Preserve independently purchased access and progress on expiry. |
| Course discounts | Woo course product. Verify the best saving once and enrolment only after qualifying fulfilment. |
| Ticket discounts | Woo ticket variation and Tickera. Verify the selected ticket and quantity. |
| Free tickets | Shared offer quota and Tickera issuance. Retry without issuing another ticket. |
| Physical discounts | Eligible Woo item only. Preserve shipping and unrelated lines. |
| Digital discounts | Eligible Woo item only. Download permission follows the fulfilled order. |
| Exclusive offers | Member Perks audience and provider-side check at redemption. Test a direct link after expiry. |

Tier-specific amounts, caps, participating items and periods remain open. Test each allocation below threshold, at threshold, above it and in the other programme alone. For dual members test both qualifying paths, concurrent claims, replay in the same period and reset in the next. Repeat hold, recovery and expiry with an independent grant. Reuse VGN-4/6/7/18 for paid journey evidence.

## Release reconciliation

Compare tracked Git blobs to local file bytes under `includes/`, `assets/`, `acf-json/` and `voelgoed-member-perks.php`. Exclude development files. The version label 0.18.0 cannot distinguish the candidates.

| Reference | Source files | Changed | Local only | Source only |
| --- | ---: | ---: | ---: | ---: |
| Parent pin `972a279be7a753594888e974132562e1cc099e24` | 207 | 49 | 41 | 0 |
| Plugin main `30f91f51a25a911e1bab18d1929bb80392c61baf` | 211 | 35 | 39 | 2 |
| [Draft #32](https://github.com/Carpe-Diem-Media/voelgoed-member-perks/pull/32) `20930a3aa47160b3b9780a12dc3cd4492eb9e32e` | 248 | 0 | 0 | 0 |

The staging tree lacks main's Masteriyo MembershipClaimProvenance and PmproMembershipRowReader files. Review the draft stack and reconcile those changes in the plugin repository before selecting a release. Follow its AGENTS.md for staging proof. The parent submodule URL now uses Carpe-Diem-Media. No release was selected or copied.
