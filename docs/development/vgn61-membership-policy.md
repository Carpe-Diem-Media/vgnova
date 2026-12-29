# VGN-61 · Membership policy and release evidence

Source review, 12 December 2026. [VGN-61](https://app.plane.so/symphony-development/browse/VGN-61) covers F-05. The owner clarified F-53–55 for this draft. F-03/04 payment evidence, release selection, staging and sign-off remain separate. The owner authorised only local draft variation pricing and tier ranks. The plugin pin and execution flags remain unchanged.

See the [manual price preview and independent programme matrices](vgn61-renewal-and-benefits.md). Staff select monthly offers separately for each programme. Specific benefit allocations remain open.

## Decisions

- One person may hold both programmes. Higher tiers inherit eligibility within their own programme. Neither cadence nor the other programme changes rank. A higher tier does not grant extra levels, discounts or claims.
- Use the best eligible membership saving once. Give competing membership offers the same priority and price basis. Member Perks chooses priority before saving. With equal priorities the 20% offer beat 10% on a R100 fixture in both input orders. A higher priority on 10% reversed that result. Check these settings before enabling offers.
- Use one shared perk record for the same free offer across programmes, both audiences, scope `per_user`, limit one per offer period. ClaimService keys that scope by user, perk and period. Duplicating records or using programme quotas defeats the shared limit. Agree period boundaries for each offer before activation.
- Ordinary cancellation stops renewal. Keep access through the paid period while pending cancellation. At term end remove only the expired source. A failed initial payment grants nothing.
- On a failed renewal, suspend that subscription's access on hold. Restore it after confirmed payment. There is no extra access window during recovery. Keep Woo Subscriptions' default retry rules. The [retry system](https://woocommerce.com/document/subscriptions/failed-payment-retry/) is disabled locally. Enabling it is a separate operational decision. If enabled and eligible, the default intervals are 12h, 12h, 24h, 48h and 72h.
- Under the [VGN-61 owner decision](https://app.plane.so/symphony-development/browse/VGN-61#comment-d24e8128-1cae-4208-b42f-50f26ebb468b), gifts belong to the recipient and require a fixed end date. Complimentary access may be open-ended. Do not infer access from a payer or email match.
- Preserve independent purchases, grants and access through the other programme. Honour completed course claims and issued tickets after membership expiry. Before activating overlapping manual and subscription access at the same level, prove the manual grant survives subscription cancellation.

## Outstanding decisions and release checks

Gift redemption mechanics, complimentary grant administration and authorisation, switching, exceptions, refunds and disputes remain open. Provider implementation and runtime acceptance are still required.

Controlled staging on schema 7 does not establish canonical source acceptance or migration compatibility. Before upgrading schema 4, verify a supported path to schema 7 and recovery from interrupted bootstrap. Preserve the health fence guard. Never advance version markers manually. Release selection, deployment and benefit activation each require separate approval.

Keep payment recovery, independent grant retention, retained progress, issued tickets, two-user privacy, Woo validation, Store API response headers, ACF and cache checks in the rollout evidence.

## NATIVE CAPABILITY REVIEW

WordPress owns account identity. PMPro groups and levels represent access. Its Woo bridge maps the parent product to a level. WCS owns recurring billing and Woo variations own the offer price. PMPro direct signup is disabled for all seven mapped levels. ACF-backed Member Perks mappings supply the ranks. Bricks consumes eligible results without authorising access or storing prices.

The installed PMPro Woo bridge listens for on-hold, cancellation, expiry and prepaid-term end. Its check includes active and pending-cancel subscriptions. It can remove a level without proving whether a separate non-subscription grant still requires it. Verify same-level overlaps before enabling paid access. The [profile refresh fix](https://github.com/Carpe-Diem-Media/voelgoed-member-perks/pull/34) invalidates stale request data after PMPro changes. It cannot protect a grant removed upstream.

### Local catalogue observations

The owner chose the current sale amount for signup and every renewal. Retain the regular amount as a reference. The seven parents remain drafts with one monthly and one annual variation each. Prices below are ZAR, shown as active amount / regular reference. Woo and WCS now report the same active amount on all 14 variations. These observations do not prove a charge.

| Programme | Tier | Rank | PMPro | Parent | Monthly | Annual |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| Vriendinneklub | Brons | 30 | 15 | 905 | 24 / 39 | 240 / 390 |
| Vriendinneklub | Silwer | 20 | 16 | 908 | 39 / 59 | 390 / 590 |
| Vriendinneklub | Goud | 10 | 17 | 911 | 79 / 99 | 790 / 990 |
| Voelgoednetwerk | Brons | 30 | 18 | 914 | 74 / 94 | 740 / 940 |
| Voelgoednetwerk | Silwer | 20 | 19 | 917 | 144 / 194 | 1440 / 1940 |
| Voelgoednetwerk | Goud | 10 | 20 | 920 | 224 / 299 | 2240 / 2990 |
| Voelgoednetwerk | Platinum | 5 | 21 | 923 | 344 / 444 | 3440 / 4440 |

Each variation lacked the WCS subscription base price. The installed WCS save handler stores the regular amount in that field. After restoring that value through Woo product metadata, WCS selected the active sale price. The variations have no scheduled sale end, signup fee or trial. Keep the products unpublished pending verification of checkout, stored subscription and renewal. Changing the catalogue does not reprice existing subscriptions. Model manual increases from the current recurring rate, rounded to the nearest R10. All existing rates stay unchanged. Effective dates, notice and execution require separate approval.

The [plugin mapping model](https://github.com/Carpe-Diem-Media/voelgoed-member-perks/blob/20930a3aa47160b3b9780a12dc3cd4492eb9e32e/docs/planning/PROGRAMME_AND_LEVEL_MAPPING_MODEL.md#93-level_rank) assigns stronger tiers smaller ranks. The original ascending ranks reversed eligibility on 78 of 140 comparisons. The corrected ACF ranks passed all 140. No member records or claims were used. A fresh readback confirmed all other mapping fields and feature flags were unchanged.

Run both read-only probes from this checkout. The first compares the prices and cadences on mapped products. The second supplies synthetic levels to the installed resolver and checks each minimum threshold against no membership, seven single tiers and twelve dual combinations. Neither probe triggers checkout or exercises fulfilment.

```sh
wp-nova eval-file "$PWD/site-code/runtime-tools/vgn61-membership-prices.php"
wp-nova eval-file "$PWD/site-code/runtime-tools/vgn61-membership-tiers.php"
```

### Benefit coverage

The local inventory has 15 published and five draft perks. Across both statuses there are 13 free, five percentage and two unspecified types. Hub and status cron are enabled. Woo discounts, subscription discounts, Blocks compatibility, course and ticket claims and notifications are off. Counts do not identify approved tier allocations.

| Capability | Existing provider and required proof |
| --- | --- |
| Premium editorial | PMPro level restrictions. Include higher eligible levels explicitly and test direct and listing access. |
| Mentorklas | Primarily a membership benefit covering courses and other content. Confirm eligible tiers and exceptions under F-73 before applying access rules. Test access to protected resources directly. |
| Free courses | Member Perks claim and Masteriyo enrolment. Preserve independently purchased access and progress on expiry. |
| Course discounts | Woo course product. Verify the best saving once and enrolment only after qualifying fulfilment. |
| Ticket discounts | Woo ticket variation and Tickera. Verify the selected ticket and quantity. |
| Free tickets | Shared offer quota and Tickera issuance. Retry without issuing another ticket. |
| Physical discounts | Eligible Woo item only. Preserve shipping and unrelated lines. |
| Digital discounts | Eligible Woo item only. Download permission follows the fulfilled order. |
| Exclusive offers | Member Perks audience and provider-side check at redemption. Test a direct link after expiry. |

The ten published course offers each target one course. Nine use all members and one uses any Vriendinneklub tier. The two published product offers and one page offer also use any Vriendinneklub tier. Two published records lack a benefit type. The four draft percentage offers explicitly select Brons and Silwer, excluding Goud in Vriendinneklub. Review those audiences before publication. A specific-tier list bypasses minimum-tier inheritance. No current record establishes a launch allocation.

Tier-specific amounts, caps, participating items and periods remain open. Test each allocation below threshold, at threshold, above it and in the other programme alone. For dual members test both qualifying paths, concurrent claims, replay in the same period and reset in the next. Repeat hold, recovery and expiry with an independent grant. Reuse VGN-4/6/7/18 for paid journey evidence.

## Release reconciliation

Compare tracked Git blobs to local file bytes under `includes/`, `assets/`, `acf-json/` and `voelgoed-member-perks.php`. Exclude development files. The version label 0.18.0 cannot distinguish the candidates.

| Reference | Source files | Changed | Local only | Source only |
| --- | ---: | ---: | ---: | ---: |
| Parent pin `972a279be7a753594888e974132562e1cc099e24` | 207 | 49 | 41 | 0 |
| Plugin main `30f91f51a25a911e1bab18d1929bb80392c61baf` | 211 | 35 | 39 | 2 |
| [Draft #32](https://github.com/Carpe-Diem-Media/voelgoed-member-perks/pull/32) `20930a3aa47160b3b9780a12dc3cd4492eb9e32e` | 248 | 0 | 0 | 0 |

The staging tree lacks main's Masteriyo MembershipClaimProvenance and PmproMembershipRowReader files. Review the draft stack and reconcile those changes in the plugin repository before selecting a release. Follow its AGENTS.md for staging proof. The parent submodule URL now uses Carpe-Diem-Media. No release was selected or copied.

### Offline compatibility check

Combining draft #32 with [#34](https://github.com/Carpe-Diem-Media/voelgoed-member-perks/pull/34) at `c759f2d259b569c309c870ca9ff0e3e99fc62eee` using `git merge-tree --write-tree` produced tree `d65287f976fd9aed84b7235c77b59c27c52e2988` without conflicts. The production difference relative to #32 was the two Masteriyo files and the profile refresh in Plugin and MembershipProfileResolver. The combined tree passed the plugin's full offline check script, including 44 membership, 157 claim and 37 Masteriyo tests. This temporary tree excludes the sibling #31 release documentation. No branch merge, deployment or pin update occurred.
