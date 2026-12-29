# VGN-78 fixture continuity

The registered LocalWP operator workspace is `$HOME/projects/runtime`. The seven
VGN-58 runners live there with their guards, assertion definitions and restricted
run evidence. Check the full inventory from the repository root before scheduling
a run. This command reads files only.

```sh
inventory="$PWD/docs/development/fixtures/vgn58.sha256"
(cd "$HOME/projects/runtime" && sha256sum --strict --check "$inventory")
```

A missing or changed file requires recovery from the controlled workspace or
a reviewed replacement before use. Never regenerate checksums to clear a mismatch.
The product suite uses FINAL-SHA256SUMS, which supersedes its initial run.
Historical result counts below identify evidence, not a current runtime pass.

| Directory under projects/runtime | Assertions and evidence | Recorded checks |
| --- | --- | ---: |
| vgn58-final-qa | Event replay timing, visibility and cleanup in cases.json and normal.json, fixtures.php. Both 02 assertion files | 473 controlled + 126 normal |
| vgn58-product-qa | Product roles and visibility in final-fixtures.php, final-assertions.jsonl | 307 |
| vgn58-publication-qa/retest-109 | Editor saves, conflicts, REST and scheduled publication in publication.php and editor-browser.php, assertions.jsonl | 150 |
| vgn58-fcm-qa | Featured discovery in discovery.php and browser.php, run-03.log | 29 |
| vgn58-vennoot-qa | Partner visibility in discovery.php, run-05.log | 101 |
| vgn58-vennoot-qa/disclosure | Commercial disclosure in discovery.php, run-02.log | 52 |
| vgn58-f46b-integration | Historical credit in discovery.php, assertions.jsonl | 160 |

## Reproduction boundary

Each run.sh pins a historical source commit and coordinates writes through PE-007.
Some runners temporarily change local ingress or install a request guard.
Keep these executables in the restricted operator workspace. Shipping them as
general repository commands would imply support for historical database, template
and provider assumptions on a different installation. Git retains their identities
and acceptance inventory. It cannot recover a lost operator workspace.

For an authorized replay, check the suite README and run.sh, match its exact
source, reviewed runtime artifact, ACF generation, Bricks conditions and rollback
point. Reconcile changed prerequisites before running. Do not bypass the head
check. For Person replay point VGN58_SOURCE at the pinned checkout and use
`./run.sh` in vgn58-final-qa for the controlled pass. Only after separately
authorized native activation use `VGN58_NORMAL=1 ./run.sh`. Verify all planned
groups executed, zero failures, guard removal and fixture cleanup. Preserve the
original logs locally and use a fresh evidence directory for each new run.

For future suites, retain the executable, guards and declared assertions before
creating fixtures. Record the exact source, prerequisites, cleanup, expected and
observed checks, and hashes. Keep request tokens, raw logs, database images and
private records out of Git and Plane.
