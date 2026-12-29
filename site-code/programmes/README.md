# VGN-88 programme authoring candidate

The owner approved the page hierarchy and local-only fictional tests for [VGN-88](https://app.plane.so/symphony-development/browse/VGN-88). VGN-57 and VGN-58 are complete. VGN-67 owns participant acceptance.

## NATIVE CAPABILITY REVIEW

| Owner | What the implementation uses | Boundary |
| --- | --- | --- |
| WORDPRESS_CORE | A directory at /programme/, child programme Pages, optional edition Pages beneath each programme. Native title, slug, image, order, draft, private, publish and page capabilities. | Publishing a child does not guarantee the parent can be viewed. |
| BRICKS | One single template assigned to the directory with children included. Breadcrumbs, native post and term loops, linked cards and the existing Mense component dc8611. Scoped ACSS variables supply typography, spacing and colour. | WordPress treats an empty inclusion list as unrestricted. The adapter supplies a no-match ID and checks public visibility. |
| ACF_PRO | Two local groups attach by page depth. Select existing content_topic terms, Person records, content and offers. | Topics are references. The Page type is outside the Platform Core taxonomy registration. No taxonomy change or duplicate classification. |
| MASTERIYO, TICKERA | Link the course, event or other source page. | Source handles curriculum, schedules, tickets and enrolments. |
| WOOCOMMERCE, WOOCOMMERCE_SUBSCRIPTIONS | Link visible store products. | No price, subscription or billing copy. |
| PMPro | Respect the current viewer's access to each record and its parent. | The participation label does not grant a right. |
| FluentCRM | Authorised CRM users can select existing draft or published email templates by ID. | References are editorial only. No recipients, campaign changes or sends. |
| FluentSnippets | A scoped adapter connects the native hierarchy, editor validation, provider visibility and Bricks queries. | No new entity, index, storage service or participant workflow. |

## Editorial workflow

1. Create a draft Page under Programme. Set its title, featured image and short public summary. Link existing topics, people, content and offers once on the programme. Use the communication selector only for approved references. Save and review before publication.
2. For an edition, select the programme as the Page parent. Add edition-specific relationships only. Use **Deurlopend** without dates or **Vaste datums** with both dates in site time. Start and end days are inclusive. An ended edition stays discoverable as **Afgeloop**. Native page order controls listing order.
3. Use public copy only. The programme template exposes titles and links to upstream records. Never put protected resources, participant information or internal communication content in page bodies. Keep restricted material in the provider. Keep a programme and its editions in draft until approved, and withdraw child Pages before unpublishing their parent. The template checks ancestors on its own routes and queries. WordPress publishes Pages independently in other surfaces such as REST and search.
4. Keep Mentorklas as an exclusive membership experience under VISION-04 and L-05. Do not publish resources or assume a qualifying membership tier. The owner resolved F-83, F-84 and F-89 for this slice. Walk in Faith remains on its separate site. Under the existing Nuwe Jy Topic, **50 Dae Uitdaging** runs in Masteriyo at the start of the year. It precedes applications to the separate, more personal Nuwe Jy makeover. This sequence is specific to Nuwe Jy.
5. On an edition, link the LMS course and approved application page. The application form, private story, before/after photographs, shortlisting and Teams interviews stay outside the public authoring record. No form intake or applicant processing is enabled. Editors choose only approved public participant stories after selection. Use the existing Article workflow for each story, public images and optional video. A public story is distinct from a private application and a Person profile.
6. Leave voting dates blank to disable Readers’ Choice. Both dates are inclusive. A reader selects a published story, confirms a verification link in their inbox and explicitly confirms the choice. One email can vote once per edition. The default hides totals from visitors. Editors can view private totals. Enable **Wys stemtellings** for public counts. Withdrawing a story removes it from voting and display without deleting previous votes.

### Mentorklas authoring

Create one draft Mentorklas child Page under Programme. In **Program · Inhoud en skakels**, use **Program: Verwante inhoud** to select published articles, courses, events and broadcasts. Arrange the selections in the intended display order, save and preview. The display filters out items the viewer cannot see and retains the order of those remaining. Native Page Order controls the order of child Pages, not these selections.

Vriendinneklub and Voelgoednetwerk remain separate programmes sharing this one collection. Show it once for an eligible dual member. **Program: Deelname** may describe it as **By lidmaatskap ingesluit**, but that choice grants no access. Eligible tiers and exceptions remain unresolved under F-73. Check the collection and each resource's direct URL against their own provider access rules. Keep the Page in draft; do not grant privileges or publish it through this workflow.

To remove an item from Mentorklas, remove its selection and save the Page. This does not withdraw the shared source or remove access or learning progress. A provider-wide withdrawal is a separate action. When withdrawing a programme hierarchy, withdraw child Pages before their parent.

### Local voting boundary

Only fictional addresses ending in .test are accepted. The local WordPress host sends verification directly to its own Mailpit SMTP listener on loopback port 10036. Open http://localhost:10035/ for the test inbox. Verification links expire after an hour. They carry no raw email and must not be copied into logs or evidence. No CRM messages or external SMTP delivery.

The installed Fluent Forms cannot enforce a unique verified ballot across simultaneous requests. WordPress add_option uses an upsert that can replace a concurrent choice. The local adapter uses a single insert into the existing options table with a unique, edition-scoped HMAC key and autoload disabled. The only stored choice is the story ID. This is the scoped exception for approved local test ballots. No schema changes or participant data. Keep the signing salt stable throughout a vote. This test does not approve production voting, communication delivery, winner arbitration, ties or awards.

## Local application and verification

Use a coordinated local mutation session only after approval. Back up the ACF generation, affected settings and Bricks documents. Preserve the active VGN-87 episode definition when constructing the runtime generation. The feature branch starts from main and must not replace that generation wholesale. Sync only group_vg_programme_links and group_vg_programme_edition. Install vg-programme.php then vg-readers-choice.php via FluentSnippets with their metadata and review before enabling. The latter registers [vg_readers_choice]. Bind programme.json as a Bricks content template to the directory and descendants. On local, template 2658 targets Page 2650 and its children. Nuwe Jy Topic template 1859 links to Page 2651. Preserve the existing Topic and promotion blocks. Keep the directory slug stable.

Run `php site-code/programmes/test.php` and `php site-code/programmes/ballot-test.php` from the repository root. Verify actual saved records, editor permissions, direct links and programme discovery on the approved local runtime before acceptance. Return temporary records to draft. To undo a local application, unassign the new template, withdraw the test pages, restore the previous Topic template, deactivate vg-readers-choice.php before vg-programme.php and restore the backed-up field definitions and generation under the coordinator after checking for intervening edits. Preserve editorial data.
