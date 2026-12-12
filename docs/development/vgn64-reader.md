# VGN-64 · Bookkart and web reading

[Plane VGN-64](https://app.plane.so/symphony-development/browse/VGN-64) covers C-04, C-05, I-01 and I-02. The app and website need the same verified account and delivery decision. Neither a catalogue entry nor a downloaded file proves an active licence.

## NATIVE CAPABILITY REVIEW

| Component | Evidence and boundary |
| --- | --- |
| WordPress and WooCommerce 11.3.1 | The existing checkout filter requires accounts for native downloads and courses. An ordinary virtual product can still have guest checkout. Woo checks customer download permissions, the order, expiry, the file and its enabled state. This does not establish a Bookkart licence or streaming right. |
| Bookkart | The [Flutter repository at 987054b](https://github.com/Carpe-Diem-Media/voelgoed_bookkart/tree/987054b7f8a960a017dfad84f9e27180133fd409) shows client expectations. The local Reader API release is described below. Deployed versions still require independent evidence. Local work in progress differs from main and was left untouched. |
| Bricks and ACF Pro | Product metadata can identify an offer. The new reader field requires an account for classified offers. A display condition cannot protect a file. Keep the library out of dashboard navigation until the provider can authorise delivery. |
| PMPro and Member Perks | Resolve an active membership benefit independently from a purchase. No tier, expiry interval, device limit or offline policy is implied by a membership name. |
| Masteriyo and podcasts | Course products can carry the downloadable flag with no files. Podcast availability is separately governed. Neither constitutes a book purchase. |

## Product editor and checkout

In the Woo product editor choose **Produk: Leesformaat** under **Produk: Digitale biblioteek**. Choose **e-Boek** or **Luisterboek** for a reader offer, including one without a Woo download. Leave ordinary products on **Geen digitale boek nie**. ACF Pro owns the select. Woo loads variation rows separately, so each row uses a native Woo select and saves the same ACF field through the validated variation action.

A variation inherits its parent unless staff select an explicit format. For a print variation of a digital title choose **Geen digitale boek nie**. Reset to **Gebruik die produk se formaat** to inherit again. Any reader item in the basket requires an account. A print exception cannot undo a separate requirement from downloads, courses, subscriptions or another item. If ACF is unavailable, a stored reader field on either record conservatively requires an account until ACF returns. No licence, file, access grant or app listing is created by this field.

## Reader API source

The separate local Bookkart worktree for `fix/reader-api-local-jwt` contains untracked `wordpress/voelgoed-reader-api` source. The library service and both REST controllers match the local 0.2.11 release ZIP byte for byte (archive SHA-256 `6a6839ea0dcd0ddb2ebfeb13a52b607d45f37768661d4dafc4f36ce7b1a99ba4`). This is separate from the committed Flutter main branch. Confirm the maintained release before deployment.

The native `vg-reader/v1` API includes login, authenticated library, assets and progress. Its library service reads Woo customer download permissions and filters files by allowed extension. The optional IQONIC compatibility controller lists customer order lines, maps details to the user's product access and handles download requests separately. The compatibility list can include ordinary merchandise. Keep the catalogue format distinct from the server's delivery decision. A classified offer without a Woo file needs a verified delivery path before sale.

## App contract observed in source

1. The authentication repository uses JWT login and a separate social login path. Signed-in requests include token and user ID headers. Derive the user from the verified session on the server and reject a conflicting supplied identity. Never use an email match alone to claim a guest order.
2. The dashboard requests customer orders with the library view. It treats Processing and Completed as candidates and adds all returned lines. The client can append earlier pages again on pagination in this revision. Preserve order and line identity for retries. Do not use the client list as the authority for settlement, grants or revocation.
3. The library opens details using the returned product ID. In 0.2.11 the compatibility controller sends the resolved Woo line product ID, which can be the variation itself. It falls back to the order line’s parent product ID if the product cannot be resolved. The file request identifies the book by that ID. The details repository reports variable, grouped and external products as unsupported and closes the screen. Checking the purchased variation on the server alone cannot make a variable parent readable. A resolved variation is distinct from a variable parent. For a mixed parent, require a supported app-visible mapping or an approved client change. Test the full path from the library through details and delivery. A print purchase must never unlock its digital sibling.
4. The details screen shows the file component only for a free title or a positive purchase flag. A membership benefit needs an eligible listing and compatible details response or a separately verified entry point. Never fabricate a paid order to expose it. The reader separately requests book downloads and recognises PDF, EPUB and audio formats. It can open local files. This does not establish offline expiry, sign-out cleanup, protected storage or revocation on a disconnected device.

Source references in that revision include `lib/screens/auth/auth_repository.dart`, `lib/screens/dashboard/dashboard_repository.dart`, `lib/utils/order_status.dart`, `lib/screens/liberary/component/purchase_book_list.dart`, `lib/screens/bookDescription/view/book_description_screen.dart`, `lib/screens/bookDescription/book_description_repository.dart`, `lib/network/network_utils.dart` and `lib/screens/liberary/component/button_download_file_component.dart`.

## Local compatibility check

Run `wp-nova eval-file "$PWD/site-code/runtime-tools/vgn64-reader.php"` from this checkout. The anonymous local check inspects route registrations and product configuration. It sends no HTTP requests to the reader and returns no customer data, file names or download links.

On 2026-12-12 the catalogue contained 34 product and variation records across published, private and draft states. The four downloadable records were Masteriyo courses with no attached downloadable files. Neither of the two native reader routes nor the four legacy client route and method pairs checked were registered under their literal paths. This inventory does not test regular-expression routes or authorisation. Guest checkout was enabled. Woo used forced delivery with the login requirement off and access after payment on. Account-required checkout alone cannot enforce login on later downloads. Do not use those settings as evidence of reader protection.

## Acceptance before sale or migration

Use a controlled identity on both surfaces and a second unrelated identity. Compare the same edition and format after paid fulfilment, a duplicate notification, a failed delivery and recovery. Exclude on-hold orders as proof of payment. Verify a member-only grant through suspension and restoration, then repeat with an independent purchase. Removing one grant must preserve another valid grant. Partial refunds need the affected line and an approved disposition. Check direct delivery requests separately from visible cards. Do not issue a new file link when ownership or the format cannot be verified.

Keep VGN-25 asset provenance and VGN-27/34 commerce migration separate. Record source system, original order, line, product, variation and approved account match before importing historical rights. Never assume numeric IDs are portable. No server route, grant store, downloadable asset, reader view or migration is created here.
