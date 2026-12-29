# VGN-62 · Learning and Mentorklas

This source change covers [VGN-62](https://app.plane.so/symphony-development/browse/VGN-62), L-01–05 and the read-only part of TV-56–59. It does not deploy Platform Core, change access, publish pages or qualify a payment or learner journey.

## NATIVE CAPABILITY REVIEW

| Owner | Capability and boundary |
| --- | --- |
| WordPress, ACF Pro | Reuse the VGN-88 Programme Page and its ordered `programme_resources` relationship for Mentorklas. It accepts articles, Masteriyo courses, events and broadcasts. The definition is in [draft #127](https://github.com/Carpe-Diem-Media/vgnova/pull/127). A link never grants access. |
| Bricks and ACSS | One private My Voelgoed template can select sections using a single current-user value. Keep the existing orders, tickets, subscriptions and learning loops. Use native archive queries for browsing. No new routes, tables or caches. |
| PMPro and Member Perks | PMPro owns active membership. Member Perks maps active levels to programmes and resolves current-user offers. Its hub resolver answers one programme at a time. The dashboard combines those two answers for presentation only. |
| Masteriyo 3.5.2 | Native courses, sections, lessons, quizzes, attempts, pass marks, resume, dates and certificates remain authoritative. A rounded summary cannot establish completion. Match the certificate add-on's enabled, template and completed-course checks. |
| WooCommerce, Subscriptions and Tickera | Keep purchases, renewals and tickets in their native owners. A reciprocal course/product link does not prove fulfilment. Billing status alone cannot erase an independent course right. |

## One member home

Use the Bricks condition on `{vg_dashboard_programme}` inside My Voelgoed. Keep general account actions, latest accessible content, upcoming bookings, orders and course progress in one place. Each section links to its dedicated archive for browsing.

| Tag value | Personalised sections | Member Perks loop scope |
| --- | --- | --- |
| `vriendinneklub` | Community, events, personal growth and selected benefits | `vriendinneklub` |
| `voelgoednetwerk` | Business, networking, professional development and selected benefits | `voelgoednetwerk` |
| `combined` | Both interests, one resume list and one copy of each shared offer | `all` |
| Empty | General account and independently owned items only | Omit personalised loops |

Use the native `vgmp_current_user_perks` query with hub display enabled and the applicable `vgmp_programme` scope. Reserve `auto` for mapped programme hub pages. Keep the existing visibility and claim switches. The tag returns no URL, claim permission or resource entitlement. Do not display a discount or free item on programme identity alone. Apply the best eligible discount once and one claim per shared offer and period.

Mentorklas is one premium collection for Vriendinne and Netwerk. Render it once for a dual member. Keep the collection and each target protected by their own provider checks, including direct URLs. Do not create a separate purchasable course or grant every tier access by default. Minimum levels and monthly selections remain unassigned. The collection path in the inventory is a VGN-88 lookup convention, not a published URL decision.

See the [Mentorklas authoring workflow](../../site-code/programmes/README.md#mentorklas-authoring) for selecting, ordering and removing resources.

## Learning lifecycle

- Keep a single Masteriyo catalogue. Check catalogue exclusion and password and membership restrictions before surfacing a course. Listing is separate from enrolment. Free enrolment, paid fulfilment, gifts and perk claims each require their own verified beneficiary and source. Never infer a gift recipient from a billing address.
- Use the same active enrolment and progress for every distribution channel. [Draft #128](https://github.com/Carpe-Diem-Media/vgnova/pull/128) adds the active-enrolment recheck. Preserve independent grants on cancellation. The existing CourseGrantResolver covers Woo lines and perk redemptions. Reconcile incomplete evidence manually. A shared native row cannot prove every grant source.
- Keep quiz attempts and scoring in Masteriyo. An incomplete course retains its resume action even at 199/200. Only show a certificate link when Masteriyo confirms completion and the course has certificates enabled and a template assigned. Download authorisation remains native.
- A cohort shares a timetable. For example, a January challenge can finish on day 50 while participants keep independently purchased access. Saving a nonempty end date schedules a single Action Scheduler job. At execution, Masteriyo rechecks the date and either cohort mode or the end-date switch. It can deactivate all course enrolments and draft the course. This is unsuitable as a signup cutoff on a shared course. Leave automatic retirement off pending a decision on access duration. No progress deletion, history migration or blanket reactivation.

## Verification and release boundary

Run from the repository root with PHP 8.5 and the registered LocalWP site. The inventory requires an anonymous CLI context. It reads published curriculum, Woo links and configuration without reading learner records.

```sh
(cd voelgoed-platform-core && ./bin/check.sh)
wp-nova eval-file "$PWD/site-code/runtime-tools/vgn62-learning.php"
```

Local snapshot on 2026-12-12 found six catalogue candidates. Only the fixture had published lessons (three). Four reciprocal Woo links led to courses without published lessons. No published quizzes, configured certificates, enabled course endings or Mentorklas Page at the proposed path were found. These counts do not prove rendered listings or successful delivery.

Before activation, confirm tiers and protected resources. Separately authorise fictional runtime tests for free, paid, gift and included access, duplicate delivery, withdrawal with surviving rights, quiz failure and retry, certificate verification, expiry and restoration. Verify direct links, cache isolation and dual-member offer deduplication in Bricks. Keep migration under VGN-26/33. Source rollback is a revert of this change. There is no data migration.
