# VGN-86 Slice 02: campaign pair layout and saved block evidence

**Local source candidate, 18 December 2026. Not a staging or publication approval.**

This is a small follow-up to [draft PR #137](https://github.com/Carpe-Diem-Media/vgnova/pull/137), not a replacement for its implementation. Parent: `f1dd63ab15cd16d36e8b138789ca01a67046e6f2`; published base: `874f83ea49946d55cc93f3a0867e19254edef3fc`. The [VGN-86 visual decision](https://app.plane.so/symphony-development/browse/VGN-86#comment-81cb787d-fb45-4e14-b69f-3407d95002dd) accepted a side-by-side pair on a wide layout and stacked panels on a phone. The [technical gate](https://app.plane.so/symphony-development/browse/VGN-86#comment-b754c010-fbcf-488f-8473-4141f3b4b2a6) still requires independent product binding and guarded native behavior. Programme: [VGN-56](https://app.plane.so/symphony-development/browse/VGN-56), catalogue requirements C-01/C-02, native F-04/F-13 presentation. This change does not implement VISION-10 account history or change commerce authority.

## Correction and evidence

1. **Responsive purchase pair.** On #137 with no source changes, Chrome reported 12 failed position checks across the two page orders at 1440 and 768 px: the panels were stacked, with media beside the form. This disagreed with the accepted pair design. The scoped pair now uses an intrinsic two-card layout when space permits; each card places its media above its own form. It stacks in a narrow container, independently of the viewport. A single product retains its wide media/form split. No action is held down to align with a taller neighbour. All 12 scenario combinations passed after the change (A, B, a single product and a 280 px container at 1440, 768 and 390 px available content widths).
2. **Independent saved block bodies.** In the installed WordPress 7.2 parser/serializer, both generated documents round-tripped exactly. Changing A's first product preserved its second product and unrelated editorial paragraph; changing B's second product preserved its first. The untouched document stayed byte-identical at each step; both originals were recovered exactly after reversal. This is a saved-format check. It does not pretend to click Save, invoke the REST API, validate Gutenberg UI blocks, create revisions or test Bricks template precedence.
3. **Unchanged native quantity behavior.** Rechecked the existing detached harness against the same generated page bodies and bound PHP as the tested candidate. Installed WooCommerce 11.3.1 templates and form handler, fictional products, a recording cart and WordPress hooks gave simple / variable / unmarked same-simple values of `2/3/2` on GET, `4/3/4` on an accepted simple request, `5/3/5` on a rejected one, `2/6/6` on an accepted variable request and `2/7/7` on a rejected one. Only the two accepted cases reached the recording cart. Two variable controls sharing the native `kleur` slug still collide on variable submission. **Do not release two variable panels or repeated parents.** Nothing here sends an order or modifies WooCommerce.

**NATIVE CAPABILITY REVIEW:** Keep the existing WordPress unsynced groups, WooCommerce Single Product blocks, Bricks template and editor-owned product selection. Only the scoped campaign CSS changes application presentation. No new plugin, JavaScript on the storefront, metadata writer, provider hook or ACF field. The installed Bricks source identifies 2.5.1; this is not evidence of application or browser behavior on the live site. The reviewed local pair preview SHA-256 was `6576824466fbc4316d0481ea0ff746843e52221ab45a0fd76e6d1e6aa73f7922`.

## Reproduce from the candidate worktree

```sh
node site-code/campaign-components/prepare.test.mjs
php site-code/fluent-snippets/tests/campaign-form-isolation.php
node site-code/campaign-components/layout-browser.test.mjs
node site-code/campaign-components/prepare.mjs 811 812 101 202 303 101 |
  php site-code/campaign-components/editor-storage.test.php "$WP_ROOT"
```

Set `WP_ROOT` to the trusted installed WordPress source root. The PHP check runs in CLI and loads only the installed parser/serializer and its libraries; it does not read the site's configuration, connect to its database or bootstrap WordPress. The Chrome check uses a fresh temporary profile, an offline local document, the generator's page and panel wrappers and real campaign CSS. Rendered Woo media, heading, price and button children are synthetic stand-ins for geometry only. It does not qualify live Bricks rendering, native cart or accessibility. Set `CHROME_BIN` if Chrome is not called `google-chrome`.

The repository gates are `(cd voelgoed-platform-core && ./bin/check.sh)`, `./site-code/bin/check-source.sh` with canonical Python 3.14.4 and PHP 8.5, and `git diff --check` against the parent. Offline desktop and installed-source checks are separate; they are not hosted CI.

## Review boundary

Do not alter the already-published PR or its CI/approval evidence by inference. A local follow-up has no hosted CI until separately published. Before staging: independent exact-diff review and exact authorization for two named protected pages, actual products and permitted writes. Then verify native editor save/reopen across both pages, real Bricks/ACSS and native form rendering, accepted/rejected and repeated additions, notices, focus, price/stock, four existing consumers, the Product 124 tree and protected-state cleanup. Keep all other consumers, checkout, providers, Member Perks, stock and entitlements unchanged. No WordPress startup, fixture creation, deployment, merge or transaction was needed for this evidence.

## LocalWP observations, 23 December 2026

The first native render of the 9c4f646 candidate exposed a difference from the detached fixture. WordPress inserted a group inner container, so the original direct-child grid missed both panels. Both desktop rows stacked. Woo's three-column form overflowed the available mobile width, Bricks added a second pair of quantity controls, and light text sat on light button backgrounds.

The regression now includes the inner container, representative native controls, and the duplicate spans. The new wrapper case failed at 1440 and 768 before the correction. The scoped styles apply the pair grid to the actual parent and wrap controls within each form. The controls keep Woo's native minus, input and plus buttons. The detached check covers five scenarios at each of three widths.

A temporary protected staging test used two editor-owned pages and a dedicated Bricks template. With the corrected template reloaded, both page orders rendered equal-width pairs at 1440 and 768 and stacked at 390. All six measurements found zero horizontal clipping within the panels and forms. The active button measured 6.5:1 and the quantity text 13.9:1 against their backgrounds. A keyboard step incremented the focused quantity independently. Only A displayed discovery, with a native product destination. Both anonymous requests required a password.

Two independent guest HTTP sessions exercised the native Woo form handler and Store API cart. Repeated simple and variable additions merged into the expected lines. Missing options, unavailable stock, a second sold-individually unit and an excess quantity preserved the basket. Each submitted quantity stayed local to its panel. Both carts were emptied. The test stopped before checkout. Browser interaction and server response checks were separate. Live focus and announcements after a rejected browser submission, product selection through the editor picker and real artwork remain unqualified. Woo placeholders were used. Some Woo prompts and notices were in English.

The pages, fixtures, template and snippet returned to draft. Product visibility, title, sale and stock controls were restored. WordPress retained automatically generated slugs and publication timestamps. Verified page content hashes and existing protected resource fingerprints matched their baselines. The corrected template remains in draft for the next reviewed run. This is staging evidence only.
