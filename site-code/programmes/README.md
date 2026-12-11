# VGN-88 programme authoring candidate

This candidate needs the catalogue decisions, scoped runtime approval and review described in [VGN-88](https://app.plane.so/symphony-development/browse/VGN-88). VGN-57 and VGN-58 are complete. VGN-67 owns participant acceptance.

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
4. Keep Mentorklas as an exclusive membership experience under VISION-04 and L-05. Do not publish resources or assume a qualifying membership tier. F-83, F-84 and F-89 reserve the relationship between Nuwe Jy and 60 Dae Uitdaging and the classification of Walk in Faith. The Nuwe Jy Topic remains independent.

## Local application and verification

Use a coordinated local mutation session only after approval. Back up the ACF generation, affected settings and Bricks documents. Preserve the active VGN-87 episode definition when constructing the runtime generation. The feature branch starts from main and must not replace that generation wholesale. Sync only group_vg_programme_links and group_vg_programme_edition. Install vg-programme.php via FluentSnippets with its metadata and review before enabling. Bind programme.json to the directory and descendants via Bricks. Keep the directory slug stable.

Run `php site-code/programmes/test.php` from the repository root. Verify actual saved records, editor permissions, direct links and programme discovery on the approved local runtime before acceptance. Return temporary records to draft. To undo a local application, unassign the new template, withdraw the test pages, deactivate the scoped snippet and restore the backed-up field definitions and generation under the coordinator after checking for intervening edits. Preserve editorial data.
