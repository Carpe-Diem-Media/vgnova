# Homepage editorial controls

[Related admin work](https://app.plane.so/symphony-development/browse/VGN-29) · [Editorial discovery](https://app.plane.so/symphony-development/browse/VGN-65)

## Editor workflow

On the static front page, open **Tuisblad · Inleiding en Ontdek meer** in the WordPress page editor. The first tab controls the headline, introduction and photo. The next three tabs follow the order of the discovery cards. Each has its own heading, description, destination and photo. Use plain text. A card uses the destination URL only. Check links again after a slug change. Internal paths such as `/voelgoed-live/` avoid tying links to the staging host.

The seven Topic links and the article, event and course lists remain automatic. Use Newsletter & CTAs for the newsletter. Use Featured Content Manager for existing Topic promotions. These three navigation cards do not replace promotional placements.

## NATIVE CAPABILITY REVIEW

WordPress owns the static front page. ACF Pro supplies the [field group](../acf-json/group_vg_home_editor.json) and Media Library selectors. Bricks renders the original elements using [settings overrides](bindings.json). The fixed positions preserve the existing ACSS classes and grid. A card without a link or heading stays hidden. All 15 inputs are required. No PHP snippet, additional CPT or global options page is needed.

The optional destination on draft 1926 uses a different template and supports one Post Object. The first discovery card links to a taxonomy term, which that selector cannot represent. Leave the draft, its group and the Topic promotions unchanged.

## LocalWP application and verification

The JSON files are a field definition and a partial settings map. Never import the map as a complete Bricks tree. A source merge does not apply the configuration.

1. Under PE-007 verify that the front page is 2530, no editor is active, and its current tree matches the reviewed baseline. Preserve its complete tree, affected post metadata and the current ACF generation. Check for existing field keys or saved values before importing. Copy the active ACF generation into a new directory, add only `group_vg_home_editor.json` and compare the two inventories. Switch the symlink under the lock, then sync only that group. Keep the previous generation intact for rollback.
2. Seed each field **by key** from the corresponding original element before binding. For text copy the exact text. For images use the attachment ID. For links retain the original URL in the ACF link array. Read all values and field references back in a fresh process. Stop on any mismatch.
3. Apply only the listed settings to the matching element IDs. Replace a named setting as a unit to remove stale literal URLs and image IDs. Keep the other settings, nesting, IDs and styles untouched. Confirm that the three card roots had no other conditions. Verify the unchanged search, feeds, Topics and newsletter.
4. Compare anonymous hero and card content, photos, links and spacing at desktop and mobile widths. Use the WordPress editor to save a heading edit and one complete card edit. Reopen the page and check the saved values. Confirm that clearing a required field blocks the save. Simulate an empty destination or title without saving and verify that only the affected card disappears. Restore any temporary edits. Keep form submissions disabled.
5. Before a reversal check for subsequent edits. Restore the original Bricks settings first. Retain edited values for reconciliation and restore the prior ACF generation only when no other change would be lost. Do not delete content as part of a layout rollback.
