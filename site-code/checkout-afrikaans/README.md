# VGN-86 · Cart and Checkout Afrikaans

## Accepted Slice 04 import

Commit `b250e1c267ea4fed1c35b1d2448ff2d547193a2f` preserves the pre-04B source. The LocalWP FluentSnippets storage file `10-local-afrikaans-frontend-labels.php` matched SHA-256 `9baef5d3dcbb88e4e6ac087aee34a809f402d62bf165ca035fd24e4f5ce1d42d`. The generated header and index identified the published, valid PHP snippet “[Local] Afrikaans frontend labels”, priority 10, run everywhere, file and editor loading off. The sidecar preserves the index condition as stored (nested JSON resolving to an empty list). The original body after the generated guard, including its PHP opening tag, hashes to `7f0866532d2ead5b974914f49e6939d6052d67459e407a89d7dbd6c024ef4bb1`. The generated wrapper and user IDs stay under FluentSnippets control.

The existing local host guard, WordPress, WooCommerce, Bricks, Masteriyo, PMPro, Fluent Forms, document titles, HTML language, empty cart and results filters remain intact. This includes the Masteriyo course sorting AJAX exception and the existing WooCommerce browser dictionary. The stored site locale is en_US. The snippet emits af-ZA HTML.

| Accepted native asset | SHA-256 or exact setting |
| --- | --- |
| Cart 72 before | `946c3b5c5b21d686a3467090b21e847b84e93243130bb40aa1fe826447f2bbc8` |
| Cart 72 accepted | `2db9d79797578e954ee3984530039864ddcfc26553be0a43b797eb753b113c94` |
| Cart catalog at Slice 04 | `68041bf24d1f2e240914729320d79891b4a26d68de8b8ef3f9f99805469574a3` |
| Checkout catalog before 04B | `cd4aae3e006011b5a812e8ffb8290956eacbef2b3a1293e658e59731a34295db` |
| Free shipping instance 1 | Only the title changed from “Free shipping” to “Gratis aflewering” wherever that rate appears |

The two HTML files capture the three headings and WordPress separator serialization. Checkout 73 content stayed unchanged. The restricted local evidence set `VGN-86/Slice04-DX69OICI` retains the original settings, screenshots, checksums and rollback instructions.

## NATIVE CAPABILITY REVIEW

WordPress loads the WooCommerce domain from `WP_LANG_DIR/plugins/woocommerce-en_US-<md5(source)>.json`. The source is the relative bundle path recorded in each file. Keep filenames tied to the installed bundle paths and recheck them after upgrades. Bricks and ACF do not own the live Checkout Block fields. No template, locale or new plugin is needed.

04B adds only the following behavior on the local configured pages outside WooCommerce endpoints. All lookups below have no gettext context.

* Checkout 73 loads the WooCommerce catalog before the frontend renders. The shared cart/checkout base uses `__('Select a %s', 'woocommerce')` for country and province prompts. Only this key is new. The existing `+ Add %s` uses the lowercased second address label. WooCommerce retains formatting and plural selection.
* WooCommerce 11.3.1 builds display data in CoreCheckoutFields and CartCheckoutUtils. Its AssetDataRegistry queues the serialized settings at footer priority 1. At priority 2 the snippet appends a before-script to `wc-settings`, ahead of its settings snapshot. This handles Country/Region, Address, Apartment, suite, etc., City, Postal code, optional Phone, South Africa, Province and the five translated ZA names. The other four province names already match. Exact English matches protect customized labels. This avoids changing field definitions, PHP country caches or staff and email gettext.
* Tickera's TC_Cart_Form supplies First Name and Last Name in `tickera-event-ticketing-system`. The Bridge passes them through `tcwb_checkout_fields_script_data`. Change only matching owner titles before its browser code adjusts capitalization. The Bridge separately localizes Attendee Info in `woocommerce-tickera-bridge` at registration. Its frontend handle reads the localized object, so the before-script changes just that heading after localization.
* On Cart 72 and Checkout 73, WordPress a11y reads Notifications from the default JS domain on DOM ready. Register Kennisgewings after wp-i18n. The live region and announcement logic remain native.

## Verification and future application

Run `node site-code/fluent-snippets/tests/checkout-labels.test.js` or `./site-code/bin/check-source.sh`. These are source fixtures with simulated WordPress hooks and browser globals. They do not prove live rendering.

After separate review and runtime authorization, acquire PE-007 coordination and containment, confirm target, current hashes, metadata, active identity, script order and recoverable backups. Stop on drift. Update only the existing full filename through an approved FluentSnippets path. The repository updater targets a different snippet. Never select by numeric prefix, copy a generated wrapper, edit the index directly or add a second snippet. Replace only the matching Checkout catalog with the reviewed file. Leave Cart 72, shipping, Cart catalog and Checkout 73 content in place.

Check desktop and mobile guest and account-required checkout, field values, validation, province selection, attendee labels and announcements under containment. For 04B rollback restore the import commit's body through the same approved path and its Checkout catalog after checking current hashes. For a separately authorized Slice 04 reversal use the prior Cart markup through WordPress, restore only the saved instance title if other settings agree and remove only matching imported catalogs. Recheck both baskets and release coordination.

The [VGN-65 placement draft](../featured/README.md) adds the Cart image link translation to the source catalog. The Slice 04 checksum above records the original file. The new placement and catalog need separate application approval.
