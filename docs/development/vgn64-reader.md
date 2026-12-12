# VGN-64 · Bookkart and web reading

[Plane VGN-64](https://app.plane.so/symphony-development/browse/VGN-64) covers C-04, C-05, I-01 and I-02. The app and website need the same verified account and delivery decision. Neither a catalogue entry nor a downloaded file proves an active licence.

## NATIVE CAPABILITY REVIEW

| Component | Evidence and boundary |
| --- | --- |
| WordPress and WooCommerce 11.3.1 | The existing checkout filter requires accounts for native downloads and courses. An ordinary virtual product can still have guest checkout. Woo checks customer download permissions, the order, expiry, the file and its enabled state. This does not establish a Bookkart licence or streaming right. |
| Bookkart | The [Flutter repository at 987054b](https://github.com/Carpe-Diem-Media/voelgoed_bookkart/tree/987054b7f8a960a017dfad84f9e27180133fd409) shows client expectations. The installed app version and deployed server implementation require independent evidence. Local work in progress differs from main and was left untouched. |
| Bricks and ACF Pro | Product metadata can identify an offer. A display condition cannot protect a file. Keep the library out of dashboard navigation until the provider can authorise delivery. |
| PMPro and Member Perks | Resolve an active membership benefit independently from a purchase. No tier, expiry interval, device limit or offline policy is implied by a membership name. |
| Masteriyo and podcasts | Course products can carry the downloadable flag with no files. Podcast availability is separately governed. Neither constitutes a book purchase. |

## App contract observed in source

1. The authentication repository uses JWT login and a separate social login path. Signed-in requests include token and user ID headers. Derive the user from the verified session on the server and reject a conflicting supplied identity. Never use an email match alone to claim a guest order.
2. The dashboard requests customer orders with the library view. It treats Processing and Completed as candidates and adds all returned lines. The client can append earlier pages again on pagination in this revision. Preserve order and line identity for retries. Do not use the client list as the authority for settlement, grants or revocation.
3. Line items carry product and variation IDs, but the library opens details by product ID. The file request identifies the book by that ID. The details repository reports variable, grouped and external products as unsupported and closes the screen. Checking the purchased variation on the server alone cannot make a variable parent readable. Prefer a separate simple Woo product per reader format, linked from one title page, subject to approval. For a mixed parent, require a supported app-visible mapping or an approved client change. Test the full path from the library through details and delivery. A print purchase must never unlock its digital sibling.
4. The details screen shows the file component only for a free title or a positive purchase flag. A membership benefit needs an eligible listing and compatible details response or a separately verified entry point. Never fabricate a paid order to expose it. The reader separately requests book downloads and recognises PDF, EPUB and audio formats. It can open local files. This does not establish offline expiry, sign-out cleanup, protected storage or revocation on a disconnected device.

Source references in that revision include `lib/screens/auth/auth_repository.dart`, `lib/screens/dashboard/dashboard_repository.dart`, `lib/utils/order_status.dart`, `lib/screens/liberary/component/purchase_book_list.dart`, `lib/screens/bookDescription/view/book_description_screen.dart` `lib/screens/bookDescription/book_description_repository.dart`, `lib/network/network_utils.dart` and `lib/screens/liberary/component/button_download_file_component.dart`.

## Local compatibility check

Run `wp-nova eval-file "$PWD/site-code/runtime-tools/vgn64-reader.php"` from this checkout. The anonymous local check inspects route registrations and product configuration. It sends no HTTP requests to the reader and returns no customer data, file names or download links.

On 2026-12-12 the catalogue contained 34 product and variation records across published, private and draft states. The four downloadable records were Masteriyo courses with no attached downloadable files. None of the four Bookkart login, library, detail or delivery route and method pairs were registered. Guest checkout was enabled. Woo used forced delivery with the login requirement off and access after payment on. Account-required checkout alone cannot enforce login on later downloads. Do not use those settings as evidence of reader protection.

## Acceptance before sale or migration

Use a controlled identity on both surfaces and a second unrelated identity. Compare the same edition and format after paid fulfilment, a duplicate notification, a failed delivery and recovery. Exclude on-hold orders as proof of payment. Verify a member-only grant through suspension and restoration, then repeat with an independent purchase. Removing one grant must preserve another valid grant. Partial refunds need the affected line and an approved disposition. Check direct delivery requests separately from visible cards. Do not issue a new file link when ownership or the format cannot be verified.

Keep VGN-25 asset provenance and VGN-27/34 commerce migration separate. Record source system, original order, line, product, variation and approved account match before importing historical rights. Never assume numeric IDs are portable. No server route, grant store, downloadable asset, reader view or migration is created here.
