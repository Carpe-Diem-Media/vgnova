# PE-007 Bricks tree writer for VGN-5B

This writer applies the approved Journey Intent edit to Bricks template `1733` and page `933`. It runs as a WP-CLI child of `site-code/bin/vgnova-runtime-mutate.php` and calls the installed Bricks `wp_ajax_bricks_save_post` handler. It does not call Bricks MCP or write Bricks postmeta directly.

The entrypoint asserts the live PE-007 session for `vgnova-local-10039` before reading the plan or invoking a write. It reasserts the session on every target read and immediately before each Bricks save. It stops unless WordPress resolves to `http://localhost:10039/`, the installed Bricks version matches the plan's profile (`2.4.5` for the VGN-5B profile, `2.5` for the VGN-86 profile), and the current WP-CLI user can edit every target the plan names through Bricks.

## Approved profiles

- **VGN-5B** (no `profile` field, `schema_version` 1): child additions to Course template `1733` and page `933`, as described below.
- **VGN-86 Single Product** (`profile` = `vgn86-single-product-124`, `schema_version` 2, `bricks_version` `2.5`): one target, WooCommerce single-product template `124` (`bricks_template`, template type `wc_product`).
- **VGN-86 Alpha and Boston refinement** (`profile` = `vgn86-alpha-boston-124`): the same target, schema and generation argument. The writer binds this operation to the complete captured 57-element before tree and the exact proposed after tree. Its inventory must match the two trees. The move allowance applies only to these fingerprints and requires separate execution authorization.

The VGN-86 Single Product profile is narrower than the VGN-5B contract. It permits changes only inside the exact `allowed_changed_ids`, `allowed_added_ids` and `allowed_removed_ids` lists. It refuses:

- any change to the 15 protected VGN-86 hook and Frames elements (`39992b`, `a6755e`, `a750e3`, `6ba902`, `be747e`, `vgpr00`–`vgpr04`, `vgpr10`–`vgpr14`), including listing them as permitted changes or removing them;
- moved or renamed existing elements, except the childless legacy stock link `d3c637`, which may become a native `product-stock` element under `38bec3` at its existing index immediately after hook `6ba902`;
- a change to where a protected element sits among its siblings: the protected elements keep their existing neighbours on each side, so the People section (`vgpr00`) and Source Event section (`vgpr10`) keep their top-level order, and a non-protected element cannot be placed between protected siblings;
- new top-level elements;
- added elements whose name is not in the approved set (`block`, `container`, `div`, `heading`, `text`, `text-basic`, and the native `product-gallery`, `product-stock`, `product-reviews`, `product-additional-information`, `product-content`, `tabs-nested`);
- any `code` element, whether added or already present in the planned after-tree.

Removals are permitted only for listed IDs. The VGN-86 profile never adds, changes or removes `code` elements through an automatic restore, so a removed `code` element cannot be restored by reversing a plan. Recovery therefore needs a separately reviewed restore plan built from the recorded before-image.

Element IDs are compared and stored as strings. Bricks IDs that contain only digits (for example the template root `939456`) therefore match their planned lists and parent references instead of becoming PHP integer array keys.

The writer sends `templateType` whenever the plan records one. Bricks 2.5 saves template content only inside its `templateType` switch, so template `124` requires it.

The revised Template 124 plan uses the Platform Core `vg_woo_product_tab` Bricks condition on the tabs container and each title/pane pair. Before any separately authorized forward run, verify the adapter is active in the installed Platform Core and both Bricks condition callbacks are registered. Bricks defaults an unhandled condition to render. Restore the original Template 124 tree before rolling back an artifact that supplies the adapter.

## Plan contract

The operator supplies one private JSON plan file and its SHA-256 as positional WP-CLI arguments. The file must be a regular file owned by the current user, have no group or world permissions, and be no larger than 4 MiB. The plan contains exactly both approved post IDs, the Bricks version, each complete before tree, each complete proposed tree, SHA-256 digests of both trees, and exact lists of changed and added element IDs.

For the Bricks 2.5 VGN-86 forward profile, append the independently reviewed Bricks reference generation as the third positional argument. Zero is valid. The writer reads native status under the Builder save lock and refuses drift or pending reference work. Refresh the review if the generation changes. VGN-5B and the separate recovery executable still take two arguments.

The writer checks both live trees and both Bricks sanitization results before the first save. It rejects removed elements, added or reordered top-level content, unlisted additions, unlisted modifications, unexpected post types, template-type changes, stale before trees, and plans whose tree digests do not match their contents. It rereads each target immediately before saving and verifies strict array equality plus the after-tree SHA-256 after Bricks returns success. When the complete planned tree is identical to the before-image, the writer still performs both preflight checks and the just-in-time read, records `verified_unchanged`, and does not invoke the native save handler.

Bricks' native handler also creates its normal post revision, updates the post modified time and editor-mode metadata, and runs the site's save hooks. It may regenerate Bricks CSS files. Those effects remain within this bounded Bricks edit. The operation does not submit Journey Intent forms or change Course, membership, commerce, or Masteriyo records.

The writer does not retry or automatically roll back a failed save. If a target fails after another has passed verification, the output lists the completed target and the failing stage. Stop, inspect both trees read-only, and prepare a separately reviewed recovery plan before another write.

## Guarded invocation

Before execution, refresh both before trees and the proposed after trees. Set the plan file to mode `0600`, confirm its owner, and obtain the SHA-256 of the exact file. Close the Bricks Builder for both targets and confirm no other writer is editing them. Then run one coordinator child command:

```sh
php site-code/bin/vgnova-runtime-mutate.php \
  --target=vgnova-local-10039 \
  --wp-root="/home/jcschoeman96/Local Sites/voelgoed-novamira/app/public" \
  --db-socket="/home/jcschoeman96/.config/Local/run/nAZNpFs99/mysql/mysqld.sock" \
  --purpose="VGN-5B Bricks trees 1733 and 933" \
  -- \
  wp --path="/home/jcschoeman96/Local Sites/voelgoed-novamira/app/public" \
    --user="APPROVED_EDITOR_LOGIN" \
    eval-file site-code/runtime-tools/write-bricks-tree.php \
    PRIVATE_PLAN_JSON_PATH REVIEWED_PLAN_SHA256
```

Replace the three uppercase placeholders with the approved editor login, the absolute private plan path, and the exact SHA-256. Do not include the plan contents in command output or logs.

The owner has approved the bounded Bricks edit, but this source PR adds no runtime authorization. Review and merge the writer first. Before any later invocation, refresh the runtime identities and complete before trees, review the exact plan and its SHA-256, confirm PE-007 lock availability and PE-008 idle status, and stop on any drift.

## VGN-86 exact-baseline recovery preparation

This separate executable is source preparation, not runtime-write authorization. Use it only after independent review and separate authorization for this exact recovery. It is limited to LocalWP `vgnova-local-10039`, Bricks `2.5`, published Single Product template `124` and template type `wc_product`. It restores only the captured tree and the two captured post-modified timestamps. The captured editor mode is `bricks`; recovery requires that value and preserves it. The template type is also checked and preserved. Existing revisions remain as audit history. It refuses external-file CSS mode; it neither restores shared resources nor reverses other effects of the earlier native save. Check those effects and all relevant runtime state separately before authorizing a recovery.

The fresh read-only Template 124 baseline captured 2026-12-10 has PHP serialized tree SHA-256 `788c9e4b04a57091d5b6e2fafff6e38b374307b5fa8e0eb22f6c320910fb3088`, post-modified and post-modified-GMT `2026-04-20 10:38:43`, and editor mode `bricks`. Its complete private post/meta/revision inventory has SHA-256 `2e226dbdeed7aeda4351859257366ed2249f6e1bc6a06383dd741668d5e341fd`; preserve that private snapshot and verify its provenance. Do not print the tree, code, or snapshot. The tree digest binds the original code elements verbatim; no arbitrary replacement code or target is accepted.

A second fixed baseline is the working 57-element tree captured read-only on 2026-12-10: PHP serialized SHA-256 `cfbcb2a6234e94e8bdab4a65c264007a334b23d809298137a60855f144925d2f`, with both post-modified timestamps `2026-12-10 15:05:40`. The private export `/tmp/vgn86-working-57-baseline-20261210.json` had SHA-256 `c4497013d8027a2a040748ced417183fc455083864cae6eb60336f17cd7ba724` at capture, owner-only mode `0600`, template type `wc_product` and editor mode `bricks`. Preserve and independently verify its provenance; temporary storage is not durable. Revision `2496` belonged to template `124` and contained the same serialized tree at capture. Bricks revision selection loads revision data into the builder; a subsequent native save is required and does not itself restore the captured timestamps, so it is not this exact recovery. The guarded executable selects one of the two fixed timestamp pairs solely from the baseline tree digest; the original baseline remains available. Neither baseline authorizes a runtime write.

For each authorized attempt, independently capture a fresh full current tree, its PHP serialized digest, both post-modified fields, editor mode, template type, post type, status, site and Bricks version. Review the exact observed current state and confirm there is no concurrent editor. Build a private JSON object with exactly these fields:

```json
{"baseline": "COMPLETE_CAPTURED_ORIGINAL_TREE_ARRAY", "current": "COMPLETE_FRESH_CURRENT_TREE_ARRAY", "current_modified": "YYYY-MM-DD HH:MM:SS", "current_modified_gmt": "YYYY-MM-DD HH:MM:SS", "current_editor_mode": "bricks"}
```

Replace both quoted placeholders with the actual complete JSON arrays, including any existing code settings unchanged; the timestamps must be copied from the freshly observed current post. Do not infer current values from the planned after-tree or historical revision. Use a private, owner-only regular file at an absolute canonical path, mode `0600`, then calculate and independently review the exact file SHA-256. The loader enforces the 4 MiB limit, ownership, permissions and reviewed file hash. The recovery validates one of the two fixed tree digests and compares the complete current tree and current timestamps against the reviewed values under database row locks immediately before writing. A plan with extra keys is rejected.

For example, with private `BASELINE_EXPORT.json` and `CURRENT_EXPORT.json` files, each containing an `elements` array and the current export also containing `post_modified`, `post_modified_gmt` and `editor_mode`, construct the file without printing its contents:

```sh
umask 077
php -r '
$b = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$c = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($b["elements"] ?? null) || !is_array($c["elements"] ?? null)
    || !is_string($c["post_modified"] ?? null) || !is_string($c["post_modified_gmt"] ?? null)
    || ($c["editor_mode"] ?? null) !== "bricks") { throw new RuntimeException("Invalid exports"); }
$p = ["baseline" => $b["elements"], "current" => $c["elements"],
      "current_modified" => $c["post_modified"], "current_modified_gmt" => $c["post_modified_gmt"],
      "current_editor_mode" => $c["editor_mode"]];
$f = fopen($argv[3], "x");
if (!$f || fwrite($f, json_encode($p, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false) { throw new RuntimeException("Plan write failed"); }
fclose($f);
' BASELINE_EXPORT.json CURRENT_EXPORT.json PRIVATE_PLAN_JSON_PATH
sha256sum PRIVATE_PLAN_JSON_PATH
```

The exports and resulting plan must be private; choose a new absolute destination path. This construction does not replace independent verification of the original digest, export provenance, identities or plan values.

After the exact source and private plan are independently reviewed, and only under separate runtime authorization, this is the executable invocation (replace placeholders and freshly resolve the registered site's socket):

```sh
vgn86_socket="REGISTERED_LOCAL_SOCKET"
/usr/bin/php8.5 site-code/bin/vgnova-runtime-mutate.php \
  --target=vgnova-local-10039 \
  --wp-root="/home/jcschoeman96/Local Sites/voelgoed-novamira/app/public" \
  --db-socket="$vgn86_socket" \
  --purpose="VGN-86 template 124 exact-baseline recovery" \
  -- \
  /usr/bin/php8.5 -d "mysqli.default_socket=$vgn86_socket" -d memory_limit=512M /usr/local/bin/wp \
    --path="/home/jcschoeman96/Local Sites/voelgoed-novamira/app/public" \
    --user="APPROVED_EDITOR_LOGIN" \
    eval-file site-code/runtime-tools/restore-vgn86-template124.php \
    PRIVATE_PLAN_JSON_PATH REVIEWED_PLAN_SHA256
```

The source uses a single non-reconnecting mysqli connection and requires transactional tables. Direct database writes are restricted to the one content metadata row and the two captured timestamps; they avoid the native save handler's unrelated global repair and save hooks. It validates inside the transaction, asserts PE-007 before writing and committing, then checks committed WordPress readback. It makes no automatic retry. An uncertain commit or failed readback requires read-only investigation and a new reviewed decision; do not repeat the command automatically. Closing the editor, checking PE-007/PE-008 coordination, the current CSS mode and external effects, and independently reviewing the candidate and plan remain prerequisites.

`clean_post_cache(124)` runs after commit. Read-only inspection on 2026-12-10 found the registered `clean_post_cache` callbacks: WooCommerce's three product/block-template invalidators return for a `bricks_template`; Bricks resets an in-request product lookup cache. WordPress also invalidates post, metadata, term and archive caches and updates its posts cache generation. Recheck the registered callbacks before any future invocation because plugins and hooks may change.
