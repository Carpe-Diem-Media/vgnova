# VGN-82 WooCommerce-backed ticket discovery

VISION-10, I-01/I-02, C-03, EV-02/EV-03 and F-03 govern this dashboard read. F-07 retains ticket lifecycle and reporting. The verified ownership policy keeps guest purchase claims separate from account access.

## Native capability review

In Tickera 3.6.0.9, `TC_Orders::get_user_orders()` uses a posts query with `_customer_user` when Bridge 1.8.0 is active. Bridge supplies the WooCommerce order post types and statuses. WooCommerce 11.3.1 stores the owner in the HPOS order with compatibility sync disabled on LocalWP. The prior zero-total fixture had an issued instance and a native WooCommerce purchaser, but the legacy query could not discover that owner. The failed dashboard assertion retained no exact rendered summary.

The Bridge adapter requests WooCommerce shop orders by customer ID in 50-order pages, ordered by ID. It processes all pages without imposing a history cutoff. Both WooCommerce stores support the `customer_id` filter and object results. The adapter checks each order's customer ID in edit context before asking Tickera for published ticket children. This preserves mixed baskets and historical issued tickets when product settings change. It verifies the instance ID, type, status, parent order and event identity and deduplicates accepted instances. The native WooCommerce order view and Tickera PDF URL remain provider-owned. PDF handling retains its existing bearer-credential and native status checks.

When Bridge is inactive, standalone Tickera history still uses the native query and an explicit `tc_orders` post author. Matching email alone cannot establish guest or foreign-order ownership. Email-only legacy history would require an independently approved ownership decision under VGN-81. The Bridge already replaces the standalone order types in its native history query. A genuine empty collection displays the existing empty copy. A failed order query or malformed order page displays the unavailable state.

## Runtime acceptance after reviewed deployment

Under a separately authorised PE-007 session, reuse the contained native zero-total checkout to issue one ticket for a deterministic future event. Give the purchaser and attendee distinct identities. Verify the stored My Voelgoed binding before selecting `brxe-vgo119`. With separate authenticated sessions, capture the purchaser's exact `1 komende kaartjie, 0 vorige kaartjies` summary and the unrelated customer's exact `Geen komende kaartjies nie.` summary. Check private/no-store headers and absence of foreign ticket data and credentials. Clean up exact owned records and generated keys. Keep the accepted bearer-PDF proof separate. This read-path change requires no change to ticket issuance, provider configuration or compatibility sync.
