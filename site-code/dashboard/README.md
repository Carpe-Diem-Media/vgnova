# My Voelgoed membership and subscriptions on LocalWP

[Membership](membership.json) belongs on page 1156 and [subscriptions](subscriptions.json) on page 1157. Both pages link to each other. The membership button opens the configured PMPro account page (60 here). The subscription button uses the WooCommerce subscriptions endpoint. Each subscription links to its owner’s native detail view when available. Leave renewals, payment methods and cancellations on the native provider screens.

### Native capability review

PMPro’s account shortcode includes management actions. The WooCommerce Subscriptions shortcode defaults to active subscriptions and its all-status table uses the provider’s labels. Neither supplies the two dashboard lists with the existing Afrikaans labels and presentation rules. The [shared display snippet](../fluent-snippets/vg-local-account-plans.php) supplies the existing DashboardRegistry items to Bricks Array loops on private signed-in pages only. Leave the array editors at `[]`, with AJAX and pagination off. Keep account data out of saved templates.

PMPro controls membership access. Membership dates describe access only. WooCommerce Subscriptions owns billing. Only active subscriptions with a current or future ISO next-payment date display that date. Billing status does not grant benefits. The benefits button requires both the dashboard’s member-area visibility and its destination. Keep the release settings and the destination’s access checks intact. No new ACF fields are needed.

### Verification and recovery

Check both original page hashes and back up both pages before activating the snippet. Apply each patch once by replacing its declared child list, merging the settings and appending its elements. Check saved bytes, search index preservation and provider records. Restore changed pages in reverse order before disabling the snippet if recovery is needed.

Run `php site-code/fluent-snippets/tests/local-account-plans.php` and `bash voelgoed-platform-core/bin/check.sh`. Compare a member without a subscription and a subscriber without membership. Check guest login return, reciprocal navigation, unavailable providers, native detail ownership, keyboard focus and responsive layout. Do not trigger payments, cancellations or benefit claims.

## Programme display

The membership page uses the dashboard programme tag to show one label for Vriendinneklub, Voelgoednetwerk or both. An empty tag shows no programme label. Keep the existing benefits button behind both visibility and destination checks. The installed Member Perks provider reserves personalised queries for configured hubs. This page does not query offers or grant benefits.

The recipe hash applies to the original page. If the membership rows are already installed, preserve them and their settings. Compare the saved tree against the earlier version, back it up and add only the three labels and their child references. Verify withdrawal, dual membership and the unavailable-provider state before release.
