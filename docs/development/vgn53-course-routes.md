# VGN-53 course product routes

[Plane VGN-53](https://app.plane.so/symphony-development/browse/VGN-53) supports VGN-86 and F-04 under L-01, L-02 and C-03. DC-19 in the foundation reconciliation register distinguishes Masteriyo enrolment from catalogue and routing behavior.

## NATIVE CAPABILITY REVIEW

Masteriyo generates Woo purchase links. Its optional AJAX mode cannot repair direct product URLs. WordPress already matches the product rewrite. The existing MU adapter excluded the product from the main query before its own single-product redirect could run. A Bricks template, ACF field or rewrite flush would leave that exclusion in place.

The repository now tracks the existing route adapter in site-code/mu-plugins. The original LocalWP file has SHA-256 c573514ebeb92246b74e78b06a702ebfd02109e1a1c3b55ac50148f16c348fd9. Keep the existing Masteriyo mapping, native account rules, Woo validation and catalogue filters. At pre_get_posts only the untyped singular flag is reliable. The named product bypasses the catalogue exclusion only when its course is published and has a destination. Draft-linked products retain the previous exclusion. At template_redirect the product is available. An ordinary mapped product links permanently to its published course. A matching purchase request redirects with 303 to the Woo cart after the native handler has run, without carrying the add parameter forward.

## Verification and rollback for v1.0.1 only

Run `php site-code/mu-plugins/tests/course-routes.php` and the source suite. For approved LocalWP testing, use PE-007 and back up the original file outside the web root. Replace only wp-content/mu-plugins/vg-masteriyo-course-products.php after verifying its hash. Never copy tests to WordPress. Check the four course mappings, a normal product, catalogue and shortcode exclusion, and guest purchase from an empty basket. Refresh the destination and confirm one line. Empty the test basket without entering checkout. Restore only if the deployed hash still matches, then verify the original hash and protected records. No payment, account creation or enrolment is needed.

## Unavailable course purchases

Masteriyo 3.5.2 constructs a Woo add-to-cart link even when the linked product is out of stock. Its Bricks course button delegates to the same enrolment template. Changing the button text or URL alone leaves an interactive control. The route adapter therefore selects a plain Afrikaans paragraph through `masteriyo_get_template` for paid, reciprocally linked course products that Woo reports out of stock. Masteriyo keeps its own start, continue, completed and pending-payment states. Free courses, unrelated products and in-stock offers keep the original template. This is presentation only. Stock enforcement stays with WooCommerce, and existing order payment requires separate qualification.

The updated adapter requires its sibling directory `vg-masteriyo-course-products/` with `unavailable.php`. For any separately authorized deployment, verify both files and stage the template before replacing the adapter. Restore the previous adapter first on rollback. Keep the template in the subdirectory so WordPress does not load it as an MU plugin. No activation, product change or purchase test is authorized by this document.
