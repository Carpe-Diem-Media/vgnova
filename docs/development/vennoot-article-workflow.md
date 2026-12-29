# Publish a partner or promotional article

Use this guide for a new standard WordPress Post. It describes the approved VGN-58 workflow and the source-controlled controls. Check that the reviewed controls and templates are active on the site before relying on them. The recorded VGN-58 acceptance is historical evidence, not a fresh check of this article.

## Choose and save the article

1. Create the article as a draft. In **Artikel: Kommersiële konteks**, choose one **Kommersiële konteks**:
   - **Promosie** for a one-off paid article. A Vennoot is not required.
   - **Leefstyl** for a longer-term commercial partner article. Select the actual partner in **Vennoot**.
   - **Eie promosie** for a Voelgoed internal campaign. Do not invent a Vennoot.
   - **Redaksioneel** for ordinary editorial content, even when it contains a promotional call to action.
2. For Leefstyl, confirm the selected Vennoot is the approved organisation, published without a password and has active partnership status. Save the draft, reopen it and check the classification and partner. The single Article field `article_vennoot` is the attribution source. The partner's related-article list is derived from it; editors do not add a second reverse relationship. Legacy display overrides are not a substitute for this field.
3. Clearly label paid, sponsored or affiliate content. Confirm the disclosure and its placement with the responsible editor. Exact disclosure copy and one-off advertiser attribution storage remain reserved decisions; do not assume the classification field supplies either. Keep commercial articles in Leefstyl or dedicated promotional placements, not ordinary editorial topic results. Search and other separately governed placements must be checked individually.
4. Save commercial changes in the draft before publishing or scheduling. Publication requires exactly one approved classification; a new Leefstyl publication also requires an eligible active Vennoot. If a save fails, reopen the draft, check the saved values and retry. Follow normal editorial approval and verify the result signed out.

Historical articles with no classification stay unclassified until an approved migration. Do not change legacy categories as part of this workflow.

## Check both directions

For a published Leefstyl article, open the article signed out and follow its active partner link. On the eligible partner profile, check the name, description and **Kommersiële vennoot van Voelgoed** disclosure. Find the exact article in the related list and follow it back. Check the article's commercial disclosure as well. The related list selects published Leefstyl articles with that exact partner; an empty list has no section. Promosie and Eie promosie do not require a partner profile or a reverse link.

Check an ordinary editorial topic listing to confirm that the commercial article is absent. Only marked editorial queries are guaranteed to apply this classification filter. Legacy, featured and search consumers have their own rules; report unexpected placements to the template maintainer rather than assuming every query is filtered.

## Changes, expiry and withdrawal

To change the classification or canonical partner on a published article, withdraw the article to a draft first, save the corrected facts, then obtain approval and publish again. Check the old and new partner pages and the article disclosure. Republishing Leefstyl requires an active eligible partner. Do not delete attribution merely because a partnership ends.

Partnership status and identity permission are separate. On the Vennoot record, an authorized editor chooses **Active**, **Paused** or **Expired** under **Vennoot Besonderhede → Vennoot Status**. Save the approved status and reopen the record to confirm it.

Check the VGN-58 Article and Vennoot templates signed out. For **Paused** or **Expired**, the active profile and offer presentation should disappear from these templates. An eligible public Leefstyl article retains its attribution and disclosure and can show the plain-text credit **Oorspronklik in samewerking met [Vennoot naam] gepubliseer.** instead of an active partner link. An existing published article need not be withdrawn solely because the partnership became inactive.

When permission to display the identity is withdrawn, the authorized editor makes the Vennoot **Private**. Preserve its partnership status and the stored article attribution. On the VGN-58 templates, check that the public profile, active link and historical credit disappear while the article's commercial disclosure remains. Renewed identity approval is needed before publishing the identity again; commercial reactivation is a separate decision. Check the partner and article again after either change. Do not infer a separate credit-only withdrawal control, automatic expiry, termination status or retention period.

**Check older placements separately after either change.** Open each affected campaign or article signed out. Legacy snippet 3 can use a category fallback when the status is unset. Its **Manual Vennoot** override (`manual_vennoot`) can still show an external partner link without checking active status. Report the placement URL and any remaining active offer or partner link to the site maintainer. After identity withdrawal, also report any remaining partner name, image or credit. Keep the withdrawal check open until the affected placements have been checked.

If a result differs, record the article and partner URLs, saved classification, partner publication and partnership statuses, expected result and signed-out result. Ask the site maintainer to check the relevant template and query. Do not change access or delete historical records to force a match.

## Authority and evidence

- [F-46 decisions and amendments](../architecture/business-discovery/VGNOVA_BUSINESS_GRILLING_REQUIREMENTS_REGISTER_v0.2.16.md#293-f-46--vennote-and-promosie-vision-05-mp-0304), including sections 30, F-46A and F-46B.
- [Commercial implementation and query boundaries](../architecture/EDITORIAL_DIMENSIONS_IMPLEMENTATION.md#commercial-context-and-explicit-partner-attribution).
- [VGN-58 acceptance record](https://app.plane.so/symphony-development/browse/VGN-58) and [fixture inventory](fixtures/README.md). Recorded checks do not prove current runtime behavior or approve real content.
