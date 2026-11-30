# VG Nova live source sites compared with staging

**Version:** v0.1.0
**Observed:** 2026-11-30
**Scope:** the public surface of `voelgoed.co.za`, `winkel.voelgoed.co.za` and `leer.voelgoed.co.za`, compared with the LocalWP staging site `voelgoed-novamira` at `localhost:10039`
**Status:** evidence report. It is not an authority, an approval or a migration plan.

## Purpose

The business register v0.2.10 §27.7 names the next authorised task as R-0: a timestamped inventory of the three source sites and LocalWP, compared against the register. The reconciliation register v0.1.10 records E105, "Source sites not accessed." This report supplies the public part of that inventory and lists what the live sites offer that staging does not yet have.

The report changes no authority. The business register, the reconciliation register and Plane VGN keep precedence. Where this report proposes a target, the proposal is a candidate for the named Plane issue to decide.

## Method and limits

Every live request was an anonymous HTTP GET with a labelled user agent. Sources were:

- the sitemap index and every child sitemap on each site;
- `/wp-json/` namespace indexes;
- `/wp-json/wp/v2/types` and `/wp-json/wp/v2/taxonomies`, with `X-WP-Total` counts from `?per_page=1` queries;
- the WooCommerce Store API product and category listings;
- the LearnDash `ldlms/v2` public course listing on leer;
- a small sample of public pages per content type.

No request logged in, posted a form, added to a cart, or called a route under a plugin namespace such as EventSales, VG Reader or Iqonic. Namespace indexes were read, but those routes were not called. One GET to the public PMPro levels page on voelgoed returned a 302 redirect to checkout. Inspection stopped at that redirect, and the checkout page was not inspected. Following reconciliation register CF-38 and E33, the requests were read-only, assessed for side effects, and avoided dynamic routes. The production MCP connection was not used.

Staging evidence is a read-only `wp eval` snapshot taken the same day. It covers post type and term counts, active plugins, product types, PMPro level count, enabled payment gateways, shipping zones and Bricks template titles. No staging data was changed.

Limits:

- A sitemap counts indexed URLs, not records. Unindexed types appear only where REST exposes them. Two such types, `promosie` and `inspirasievrou`, carry 256 records between them.
- Nothing private is visible. Customers, orders, subscriptions, PMPro members, enrolments, learner progress, ticket holders, reader entitlements, redirect rules, automations, email templates, drafts and menus are all UNKNOWN. Several of these fall under the P0 rows in business register §27.7: identity and entitlements, billing to PMPro, payment to fulfilment, and Tickera check-in. Reader rights are P1 there. All of them need authorised, privacy-safe extracts under VGN-23 and VGN-55.
- Counts come from two bases. Sitemaps count indexed URLs, and REST `X-WP-Total` counts public records. Where they differ, the table names the basis.
- Plugin presence was inferred from REST namespaces and front-end asset paths. Presence does not prove a feature is configured or used.
- Records were not checked for quality, duplication or test status, apart from the test records noted in the legacy candidates below.
- The report records no personal data. Author, mentor and presenter names are omitted, even where public.

Working evidence for this report is held outside the repository: raw sitemaps, three per-site inventories and the staging snapshot. A reviewer can repeat every live count with the endpoints listed in the appendix.

## Summary

The three live sites expose 8,016 indexed URLs: 2,425 on voelgoed, 152 on winkel and 5,439 on leer. Staging holds temporary test content, as the `AGENTS.md` staging rules allow. So the main gap is content volume, plus five capability areas with no staging model at all (audio and video formats, mentor content, programmes, help content and the reader app), and the platform services that keep URLs, payments and apps working at cutover.

| Area | Live public evidence | Staging on 2026-11-30 |
|---|---|---|
| Articles | 1,080 indexed (1,090 in REST), 105 categories, 18 tags | 2 posts; `content_topic` 55 terms, `content_category` 13 |
| Audio, video and podcasts | REST: 274 audio, 244 video, 72 podcast episodes; Spotify and Vimeo embeds | No content type; `uitsending` 5, `editorial_format` 3 terms |
| Mentor content | REST: 123 mentor bundles, 29 sessions, 33 mentor terms | None |
| Courses | 113 LearnDash courses, 4,301 lessons, 39 topics, 545 groups | 7 Masteriyo courses (6 published), 3 lessons, 2 sections |
| Products | 283 public Store API rows across the three sites | 8 published products |
| Events | REST: 14 Tickera events plus 41 listings in five legacy types | 17 Tickera events |
| Promotions and competitions | 226 promotions, 30 Inspirasievrou entries, 5 raffles | 0 competition rows |
| Media library | 7,776 public attachments | 92 attachments |
| SEO and redirects | Yoast on all three sites; Redirection on voelgoed and winkel | No SEO or redirect plugin installed |
| Payments | Payflex widget on winkel; Yoco and Pargo integrations registered, checkout use UNKNOWN | Woo test gateway only; PMPro on Paystack |
| Reader app | `vg-reader/v1` library, file delivery and progress API; Iqonic mobile store API | None |

Three findings change planning assumptions:

1. **The learning estate is about 7.5 times larger than recorded.** `AGENTS.md` describes "15 LearnDash courses". Leer publishes 113 courses and 4,301 lessons, and 95 of the courses link to WooCommerce products. VGN-26 and VGN-33 should be sized from this count, or from a fuller authorised extract.
2. **Article volume and URL shape differ from the plan.** `AGENTS.md` says "500+ articles". Voelgoed indexes 1,080 at root-level URLs such as `/{slug}/`. Staging uses `/content/%postname%/`, so every article URL changes at cutover. No redirect tool is installed on staging yet. VGN-30 and R-X-04 own this.
3. **Apps may depend on winkel endpoints.** The Voelgoed Boeke reader instructions, `vg-reader/v1` and the Iqonic API suggest that mobile clients call winkel directly. Which app uses which route is UNKNOWN. If they do, retiring winkel without a plan for those clients could break purchased-book access, against C-04, which requires reading in both the existing app and on the web. VGN-64 and VGN-30 own this.

## Capability gap table

Status uses the R-2 vocabulary from business register §27.6. It describes staging only:

- `NOT_IMPLEMENTED`: nothing on staging serves this live capability.
- `PARTIAL`: the target model or plugin exists on staging, but content, configuration or a mapping is missing.
- `CONFLICT`: sources disagree.
- `UNKNOWN`: the evidence cannot settle it.

No row is `EXISTS_AND_VERIFIED`, because this review proved no staging behaviour. The status names come from §27.6; the definitions above are this report's own. Rows marked UNKNOWN with "none recorded" have no confirmed business requirement yet.

Requirement IDs are business register v0.2.10 rows, except R-X-04, which is a reconciliation register v0.1.10 row.

### Editorial, media and people

| ID | Live capability and volume | Staging | Status | Requirements | Plane | Next action |
|---|---|---|---|---|---|---|
| LS-01 | Articles: voelgoed 1,080 indexed, 1,090 in REST. Article and Person schema on singles. Comment markup present | 2 posts. Topic model and article templates exist | PARTIAL | E-02, E-04; R-X-04 (reconciliation register) | VGN-24, VGN-32 | Authorised article export with IDs, URLs, categories, authors, access level and status |
| LS-02 | Article taxonomy: 105 categories in REST. The 88 indexed categories fall in 11 branches (Geloof, Nuwe Jy, Self, Leefstyl, Mensstories, Ouerskap, Werk + Geld, Huwelik, Redakteurskeuse, Vennote, Promosies). 18 tags | `content_topic` 55, `content_category` 13, `editorial_format` 3 | PARTIAL | E-01 to E-03 | VGN-24, VGN-65 | Map all 105 live categories to topics, Leefstyl or commercial placement. The existing local mapping covers staging terms only |
| LS-03 | Promotions: `promosie` 226 records, REST only, not indexed. `adverteerder-artikel` 3 | No promotion type. `vennoot` 7 records | UNKNOWN | E-03, MP-03, MP-04 | VGN-65, VGN-58 | Owner decides the one-off promotion target. MP-04 attribution is open |
| LS-04 | REST: audio 274, video 244, podcast episodes 72. Embeds from Spotify for Podcasters and Vimeo | No audio, video or podcast type. `uitsending` covers Voelgoed Live only | NOT_IMPLEMENTED | E-02, A-01 to A-05 | VGN-25, VGN-66, VGN-24 | Decide the target per format. E-02 did not select dedicated format archives, and does not authorise removing existing ones |
| LS-05 | Mentor content (REST): `mentor-bundle` 123, `mentor-sessie` 29, `mentor` taxonomy 33 terms, `aanbieder` 4 terms. Mentorklas landing page. MentorMaandag tag | `medewerker` 5, `person` 1. No mentor content | NOT_IMPLEMENTED | MP-01, MP-02, L-05 | VGN-58, VGN-62, VGN-23 | Map mentor and presenter terms to Mense. Decide whether bundles and sessions belong under Mentorklas (L-05). `AGENTS.md` forbids reviving a `mentor` post type |
| LS-06 | Webinars: `webinar` 26 in REST, Elementor forms on the webinar page. Separately, `funksie-subkategorie` has an online-workshop term | None | NOT_IMPLEMENTED | EV-01 | VGN-63, VGN-66 | Decide whether a webinar is an online event (EV-01), a recording, or both |
| LS-07 | Pages (REST): voelgoed 235, winkel 80, leer 109. `e-landing-page` 1, `slider` 10, `page_tag` 1 | 36 published pages, 33 Bricks templates | NOT_IMPLEMENTED | R-X-04 | VGN-29, VGN-36, VGN-30 | Classify each page as rebuild, redirect or retire before cutover |
| LS-08 | Media library: voelgoed 5,529, winkel 1,409, leer 838 attachments | 92 attachments | NOT_IMPLEMENTED | A-05, R-X-04 | VGN-24, VGN-25, VGN-32 | Media inventory with rights, sizes and consumers |
| LS-09 | Advertising: AdRotate assets on voelgoed | None | UNKNOWN | E-01, E-03 | VGN-65 | Decide whether ad placements continue and how they relate to Leefstyl |

### Memberships, commerce and digital library

| ID | Live capability and volume | Staging | Status | Requirements | Plane | Next action |
|---|---|---|---|---|---|---|
| LS-10 | Membership offers: Voelgoednetwerk Brons R49, Silwer R89 and Goud R149 a month. Vriendinneklub R39 a month. Voelgoed has 9 subscription and 2 variable-subscription products. Leer has 4 subscription products. Content Control on voelgoed | PMPro 7 levels, Woo Subscriptions active with 0 subscription products, Member Perks | PARTIAL | M-01 to M-04B, E-04 | VGN-4, VGN-6, VGN-27, VGN-61 | Map live offers and tiers to PMPro levels. Member counts and billing state need an authorised extract |
| LS-11 | Catalogue: voelgoed 123 (80 simple, 32 variable, 9 subscription, 2 variable subscription; 80 in Kaartjie). Winkel 30 listed, 36 singles (16 e-books, 3 digital magazines, printed books, gift packs). Leer 130 (98 course-type, 22 simple, 4 subscription, 3 licence, 2 grouped, 1 variable) | 8 published products: 4 course, 4 simple | NOT_IMPLEMENTED | C-01, C-02 | VGN-27, VGN-34 | One catalogue inventory across three stores. Check for products sold on more than one site |
| LS-12 | WooCommerce extensions: Product Bundles (voelgoed, leer), Name Your Price (voelgoed), All Products for Subscriptions (voelgoed, leer), Gift Cards with R200 and R2,500 vouchers (leer), Follow-Up Emails (leer), wishlist and catalog mode (winkel) | None of these | NOT_IMPLEMENTED | M-02, L-02, C-01 | VGN-27, VGN-60 | Decide per extension: keep, replace natively or drop. Gift cards may serve M-02 and L-02 gifting |
| LS-13 | Payments and delivery: Payflex widget on winkel product pages. Yoco namespaces registered on winkel and leer, and Pargo on winkel; whether shoppers can use them at checkout is UNKNOWN. The voelgoed gateway was not visible | Woo test gateway only. PMPro uses Paystack, with Payfast installed. One South Africa zone with free shipping | NOT_IMPLEMENTED | C-02, C-03 | VGN-60, VGN-27 | Owner chooses gateways and shipping for VG Nova. No business register row decides a provider |
| LS-14 | Digital books and reader app: Voelgoed Boeke app instructions; `vg-reader/v1` lists library, signed file delivery and reading progress; `jwt-auth/v1`; Iqonic store, cart and customer API | No reader or mobile store namespace in staging REST | NOT_IMPLEMENTED | C-04, C-05, I-01 | VGN-25, VGN-64, VGN-30 | Inventory app clients and their endpoints before any winkel change. Entitlement source is P1 in §27.7 |
| LS-15 | Facebook for WooCommerce on winkel and leer, with configuration, webhook and WhatsApp routes | None | UNKNOWN | none recorded | VGN-27 | Decide whether the Meta catalogue feed continues |

### Learning and programmes

| ID | Live capability and volume | Staging | Status | Requirements | Plane | Next action |
|---|---|---|---|---|---|---|
| LS-16 | Courses: 113 LearnDash courses. 15 course categories in REST, 14 indexed (oudio 45, video 26, mentorklas 19, aanlyn-kursusse 17, uitdagings 10, selfhelp 9, funksies 8, selfoon-program 5, inisiatiewe 4, sondagstilword 3, ouerskap 2, webinare 2, e-bybel 1, video-aantrekgids 1). Access: 102 closed, 6 free, 5 pay-now. 95 linked to Woo products priced R39 to R249 | 7 Masteriyo courses, 6 published | NOT_IMPLEMENTED | L-01, L-02 | VGN-26, VGN-33, VGN-18 | Re-scope VGN-26 to 113 courses. Use the public course-to-product links as the starting map |
| LS-17 | Curriculum: 4,301 lessons, 39 topics, 1 test quiz, 1 test question. Certificates are 0 on all 113 courses. Exams, essays and assignments are 0 | 3 lessons, 2 sections, 0 quizzes | NOT_IMPLEMENTED | L-03 | VGN-26, VGN-62 | Lesson migration plan. L-03 requires certificates and assessments, but live uses neither, so these would be new |
| LS-18 | Groups: 545 LearnDash groups (REST) with Uncanny Groups management and reporting. Numbered slugs suggest cohorts | None | UNKNOWN | L-03, P-03 | VGN-26, VGN-67 | Authorised read of group purpose and membership before choosing a target |
| LS-19 | Learning add-ons: Uncanny Toolkit Pro, Uncanny Automator (1 recipe), course reviews, course grid, student counts, OneSignal web push | None | UNKNOWN | P-05, L-04 | VGN-62, VGN-69 | List which add-on features learners actually see, then check Masteriyo natively |
| LS-20 | Programmes: `uitdaging` 3 in REST (including Nuwe Jy 60 Dae), leer Inisiatiewe navigation (Eerste5 plans), 10 challenge courses | Nuwe Jy discovery hub template, `nuwe-jy` topic, no programme model | NOT_IMPLEMENTED | P-01 to P-05 | VGN-67 | Owner decides the Nuwe Jy and 60 Dae relationship (open in P-01) |
| LS-21 | Help content: Helpie FAQ with 142 FAQs and 18 categories in REST, and 2 groups. The groups cover the 60 Dae programme and meal plans. FAQ pages on winkel | None | NOT_IMPLEMENTED | P-05 | VGN-67, VGN-29 | Choose a native target, such as pages or an ACF repeater, before adding any FAQ plugin |

### Events, competitions and CRM

| ID | Live capability and volume | Staging | Status | Requirements | Plane | Next action |
|---|---|---|---|---|---|---|
| LS-22 | Ticketing: Tickera 14 events (REST), 6 event categories, Seating Charts with mobile zoom, Bridge for WooCommerce, 80 ticket products. The `eventsales/v1` namespace is registered | Tickera, Seating Charts and Bridge active. 17 events, 8 event categories | PARTIAL | EV-01 to EV-05 | VGN-28, VGN-35, VGN-63, VGN-9 | Event and ticket history export. EventSales is F-79 future direction |
| LS-23 | Legacy event listings (REST): `funksie` 19, `eksterne-funksie` 14, `feeste-markte` 3, `sport-gholfdae` 2, `reisklub-toer` 3 | None | NOT_IMPLEMENTED | EV-01 | VGN-28, VGN-63 | Map each to Tickera events with `event_category`. EV-01 rules out one post type per event type |
| LS-24 | Competitions: `inspirasievrou` 30 (REST only), `lootjies-kompetisies` 5 raffle pages, one showing R20, 3 paid entry packs on winkel | `kompetisie` and `kompetisie_entry` registered with 0 rows | CONFLICT | K-01 to K-05 | VGN-68 | Resolve the `competition` versus `kompetisie` key conflict (§27.5 row 8), then map entries and results |
| LS-25 | Forms and CRM: Fluent Forms, FluentCRM and Brevo on voelgoed. Elementor forms on voelgoed and winkel; the leer form provider is UNKNOWN. Brevo for Woo on leer. Newsletter and unsubscribe pages on winkel | Fluent Forms, FluentCRM, FluentSMTP | PARTIAL | I-03 | VGN-69 | Inventory forms by purpose and Brevo lists. FluentCRM is the owner-selected CRM |

### Platform services

| ID | Live capability and volume | Staging | Status | Requirements | Plane | Next action |
|---|---|---|---|---|---|---|
| LS-26 | SEO: Yoast on all three. Article, Person, Product, Offer, BreadcrumbList and SearchAction schema. Sitemaps and robots | No SEO plugin installed. `AGENTS.md` names Rank Math | NOT_IMPLEMENTED | R-X-04 | VGN-10, VGN-17 | Choose the SEO plugin and plan Yoast metadata transfer |
| LS-27 | Redirects and URL shape: Redirection on voelgoed and winkel. Articles at `/{slug}/`, courses at `/courses/`, lessons at `/lessons/`, products at `/product/`. 8,016 indexed URLs | No redirect plugin. Permalink structure `/content/%postname%/`. Courses at `/leer/{slug}/` per `AGENTS.md` | NOT_IMPLEMENTED | R-X-04 | VGN-30 | Build the URL map from the sitemaps, then export live redirect rules under authorised access |
| LS-28 | Analytics and consent: Google Tag Manager and Meta Pixel on all three, a Google Analytics marker on voelgoed. CookieYes observed on leer; consent on voelgoed and winkel UNKNOWN | No consent tool. Tracking not inspected | UNKNOWN | none recorded | VGN-10, VGN-31 | Consent and tag plan. VGN-31 already tracks the legacy analytics and consent assumptions |
| LS-29 | Translation: TranslatePress assets on all three | None | UNKNOWN | none recorded | VGN-23 | Check whether any translated content exists |
| LS-30 | Caching and CDN: Cloudflare on all three, LiteSpeed on voelgoed and winkel, Perfmatters and WP-Optimize on voelgoed | Not inspected | UNKNOWN | none recorded | VGN-10 | Covered by hardening. Measure before adding a cache layer |

## What staging has that live does not

This is context, not a gap. Staging carries target capabilities with no live counterpart:

- the seven-pillar `content_topic` model;
- the Mense `person` and `medewerker` profiles with relationship authority;
- the `uitsending` Voelgoed Live model;
- Masteriyo;
- Member Perks and Platform Core;
- WooCommerce Subscriptions wired to PMPro;
- the unified customer dashboard shells;
- Bricks templates for these areas.

The live sites run Elementor with Astra, Urna or eCademy themes. None of that presentation layer migrates.

## Legacy and retirement candidates

The live sites hold the following records, which are unlikely to need migration. They are listed only so that VGN-23 and VGN-30 can confirm them. None is approved for removal here.

- Winkel Urna theme records: 26 across six `tbay_*` types. About 16 theme demo pages and 11 alternate storefront layouts.
- Test records: winkel `testbook` and `test-e-boek`, the leer test quiz and question, the default sample post on leer, and `sample-page` on winkel.
- Empty registered types: `aansoeke-aansluiting`, `resensie`, `skrywer`, `elementor_snippet` and `wpcode-blocks`.
- Six winkel product singles absent from the Store API. Their ownership and visibility must be recorded before anyone calls them obsolete.

## Documentation discrepancies

`AGENTS.md` records "500+ articles", "15 LearnDash courses" and "50+ products". The public counts on 2026-11-30 are 1,080 indexed articles, 113 courses and 283 Store API products. This report does not edit `AGENTS.md`. The owner should decide whether to update those figures.

## Recommended order

1. Owner authorises privacy-safe, read-only extracts for the P0 items this review could not see: customers, orders, subscriptions, members, enrolments, progress and tickets. Include reader entitlements, which §27.7 rates P1 (VGN-23, VGN-55).
2. Re-scope VGN-26 and VGN-33 to 113 courses and 4,301 lessons. Re-scope VGN-24 and VGN-32 to these REST counts: 1,090 articles, 590 audio, video and podcast items, 152 mentor items and 226 promotions.
3. Inventory reader-app and mobile-app clients before any winkel change (VGN-64).
4. Settle the open decisions this report surfaces:
   - the format target for audio, video and podcasts (LS-04);
   - the promotion target (LS-03);
   - mentor content placement (LS-05);
   - the webinar classification (LS-06);
   - the purpose of the 545 groups (LS-18);
   - payment and shipping providers (LS-13);
   - the SEO plugin (LS-26);
   - the competition key (LS-24).
5. Build the URL map from the sitemaps listed below (VGN-30).

## Appendix: indexed URL counts

Counts are `<url>` entries per child sitemap on 2026-11-30. The newest `lastmod` date shows whether a type is still active.

| Site | Sitemap | URLs | Newest lastmod |
|---|---|---:|---|
| voelgoed | post (2 files) | 1,080 | 2026-11-25 |
| voelgoed | page | 215 | 2026-11-26 |
| voelgoed | oudio | 275 | 2026-11-23 |
| voelgoed | video | 244 | 2026-11-16 |
| voelgoed | product | 124 | 2026-11-29 |
| voelgoed | mentor-bundle | 123 | 2026-11-16 |
| voelgoed | category | 88 | 2026-11-25 |
| voelgoed | podsending | 73 | 2024-12-12 |
| voelgoed | mentor (taxonomy) | 32 | 2026-11-23 |
| voelgoed | mentor-sessie | 30 | 2025-05-28 |
| voelgoed | webinar | 27 | 2026-11-30 |
| voelgoed | funksie | 19 | 2026-11-03 |
| voelgoed | tc_events | 15 | 2026-09-09 |
| voelgoed | eksterne-funksie | 12 | 2026-11-25 |
| voelgoed | post_tag | 10 | 2026-11-24 |
| voelgoed | product_cat | 10 | 2026-11-29 |
| voelgoed | slider | 10 | 2024-07-11 |
| voelgoed | author | 6 | 2026-11-10 |
| voelgoed | lootjies-kompetisies | 5 | 2026-11-26 |
| voelgoed | uitdaging | 4 | 2024-10-28 |
| voelgoed | aanbieder (taxonomy) | 4 | 2024-12-12 |
| voelgoed | funksie-subkategorie | 4 | 2025-03-10 |
| voelgoed | adverteerder-artikel | 3 | 2024-07-23 |
| voelgoed | feeste-markte | 3 | 2026-09-28 |
| voelgoed | reisklub-toer | 3 | 2026-10-07 |
| voelgoed | sport-gholfdae | 2 | 2026-06-30 |
| voelgoed | e-landing-page, event_category, page_tag, product_tag | 1 each | various |
| winkel | page | 79 | 2026-10-16 |
| winkel | product | 37 | 2026-11-30 |
| winkel | product_cat | 7 | 2026-11-30 |
| winkel | product_tag | 3 | 2026-11-29 |
| winkel | `tbay_*` theme records (6 sitemaps) | 26 | 2026-08-13 |
| leer | sfwd-lessons (5 files) | 4,301 | 2026-11-26 |
| leer | groups | 546 | 2026-04-29 |
| leer | helpie_faq | 143 | 2026-11-24 |
| leer | product | 131 | 2026-11-30 |
| leer | sfwd-courses | 114 | 2026-11-28 |
| leer | page | 109 | 2026-11-25 |
| leer | sfwd-topic | 39 | 2021-10-21 |
| leer | helpie_faq_category | 17 | 2026-11-24 |
| leer | product_cat | 15 | 2026-11-30 |
| leer | ld_course_category | 14 | 2026-11-28 |
| leer | post | 3 | 2020-11-10 |
| leer | category | 2 | 2020-11-10 |
| leer | helpie_faq_group | 2 | 2026-11-24 |
| leer | sfwd-quiz, header, author | 1 each | various |

Endpoints for repeating the counts: `https://<site>/sitemap_index.xml`, `https://<site>/wp-json/`, `https://<site>/wp-json/wp/v2/<rest_base>?per_page=1` (read `X-WP-Total`), `https://<site>/wp-json/wc/store/v1/products?per_page=100`, and on leer `https://leer.voelgoed.co.za/wp-json/ldlms/v2/sfwd-courses?per_page=100&_fields=price_type`. Add `&page=2` where a listing has more than 100 rows.
