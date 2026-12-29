# Event calendar preview · VISION-07 and EV-01

[Calendar binding](calendar.json) covers LocalWP archive 2565 only. Check its serialized before hash. Replace only the listed settings, children and parents and append the new elements. Preserve the date picker, event cards and their original URLs. The calendar has no ownership or subject requirement. Keep the existing topic hub rule separate. See the editor steps below.

For CAL-02, the `evarrw` settings retain the native text link, its class and `{post_url}`, and add an `aria-label` containing the visible wording and `{post_title}`. Check the target's existing settings before replacing them and preserve any other settings on the target. CAL-03 adds scroll margin to that link class in the calendar's existing Bricks custom CSS.

After a separately authorized update, use uninterrupted Tab navigation on the fully styled calendar at narrow and wide viewports. Confirm each event link has a distinct accessible name, retains its original destination and shows its entire focus outline without clipping at the viewport edge. Check the cards and existing filters as well.

## Native capability review

Tickera 3.6.0.9 owns dates, categories, tickets and the full venue address in `event_location`. Its free-text addresses cannot group different venues by town. ACF registers the [town list](../acf-json/taxonomy_event_town.json) only for `tc_events`. The [editor field](../acf-json/group_vg_event_town.json) is a searchable, optional single select. It loads and saves WordPress terms. The default taxonomy box and quick edit are disabled. ACF lets category managers add shared towns from the field. For renames, use the WordPress term manager at `/wp-admin/edit-tags.php?taxonomy=event_town&post_type=tc_events`. No separate public town archives or custom search code are needed.

Load both ACF definitions before registering the calendar filters. Bricks reads the `event_town` term relationship on `evloop`, never the ACF field metadata or Tickera address. Index both the category and town filters through Bricks and preserve existing registrations. Check `?vg_dorp=pretoria` with two different venues, change one to another town, then clear it. Check that a selected town can be cleared after a category gives zero results. No towns are seeded or assigned automatically.

The [LocalWP clock adapter](../fluent-snippets/vg-local-calendar.php) uses Johannesburg time on evloop because the Bricks current date tag follows the UTC site clock. It handles the original query before filter counts and the restored AJAX snapshot after Bricks merges it. The scoped ACSS rules style the shared toolbar and native filter inputs. No ticket, checkout or site timezone changes are required.

Before activation verify the town picker, filter indexes and archive assignment on the target. Test distinct addresses, events without a town, date endpoints, both date directions, alphabetical order, protected events and reset. No live installation is implied by this binding.

On a configured calendar, keep the existing controls. Back up the current tree, confirm the element IDs and link destination, and apply only the link attributes and scroll margin. Verify that the filter indexes are unchanged and restore the matching backup if verification fails.

## Event calendar preview on LocalWP

Both external and Voelgoed events belong on the same upcoming calendar at `/events/`. The **Voelgoed-geleentheid** switch controls topic hub eligibility only.

1. In Tickera, choose the event categories that apply. Use **Aanlyn** for online attendance. A hybrid workshop can carry both its workshop category and Aanlyn.
2. Enter the full venue and street address in Tickera’s **Event location** for the event page and tickets.
3. Under **Event: Ligging**, type part of the town name into **Event: Dorp of stad** and select one match. Choose Pretoria for both Pretoria venues even if their street addresses differ. For a hybrid event, select the physical town and the Aanlyn category. For online-only events, leave the town blank.
4. Search first to avoid duplicates. If the town is missing, staff who can manage categories can use **+** beside the field to add it once. If you cannot see **+**, ask a category manager to add the town. Reuse that entry on future events. To correct one event, change or clear its selection and save. Renaming the shared town affects all events that use it.
5. Set the start and end in South African time. The calendar lists events up to their start. The date picker matches the start date, including both selected days.
6. Check **Dorp of stad** on the calendar signed out. Combine a town with a category and dates. Open each result and confirm the original venue and ticket link. Choose **Herstel alles** to restore earliest starts first.

Existing events need a town selection to appear under a town. A blank selection keeps the event in the unfiltered calendar. The calendar never guesses a town from an address. The town selector stays hidden when no towns are available.
