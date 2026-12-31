#!/usr/bin/env bash
set -euo pipefail

repo_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$repo_root"

php site-code/voelgoed-platform-core/tests/run-commercial-context-tests.php
php site-code/fluent-snippets/tests/vennoot-privacy.php
php site-code/voelgoed-platform-core/tests/run-content-topic-tests.php
python3 -B site-code/discovery/test_topic_links.py
php site-code/voelgoed-platform-core/tests/run-content-topic-woo-tests.php
php site-code/voelgoed-platform-core/tests/run-event-participation-tests.php
php site-code/voelgoed-platform-core/tests/run-event-participation-bricks-tests.php
php site-code/voelgoed-platform-core/tests/run-event-role-seeder-tests.php
php site-code/voelgoed-platform-core/tests/run-journey-intent-tests.php
php site-code/voelgoed-platform-core/tests/run-course-purchase-provenance-tests.php
php site-code/voelgoed-platform-core/tests/run-course-refund-attribution-tests.php
php site-code/voelgoed-platform-core/tests/run-ticket-refund-guard-tests.php
php site-code/voelgoed-platform-core/tests/run-ticket-refund-admin-tests.php
node site-code/voelgoed-platform-core/tests/js/ticket-refund-admin.test.js
php site-code/voelgoed-platform-core/tests/run-course-lesson-access-tests.php
php site-code/voelgoed-platform-core/tests/run-course-paid-evidence-tests.php
php site-code/voelgoed-platform-core/tests/run-course-enrollment-guard-tests.php
php site-code/voelgoed-platform-core/tests/run-course-receipt-guard-tests.php
php site-code/voelgoed-platform-core/tests/run-course-receipt-release-tests.php
php site-code/voelgoed-platform-core/tests/run-paystack-integrity-tests.php
node site-code/voelgoed-platform-core/tests/js/journey-intent-focus.test.js
php site-code/voelgoed-platform-core/tests/run-product-contribution-tests.php
php site-code/voelgoed-platform-core/tests/run-product-people-tests.php
php site-code/voelgoed-platform-core/tests/run-product-reader-tests.php
php site-code/voelgoed-platform-core/tests/run-product-tab-conditions-tests.php
php site-code/voelgoed-platform-core/tests/run-person-native-relationship-tests.php
php site-code/person-foundation/tests/run-person-foundation-tests.php
php site-code/person-foundation/tests/run-person-profile-migration-tests.php
php site-code/event-participation/tests/run-event-participation-foundation-tests.php
php site-code/editorial-dimensions/tests/run-editorial-dimensions-tests.php
php site-code/mu-plugins/tests/course-routes.php
php site-code/fluent-snippets/tests/run-source-tests.php
php site-code/fluent-snippets/tests/local-account-plans.php
python3 -B site-code/dashboard/test_membership.py
python3 -B site-code/dashboard/test_hub_return.py
php site-code/fluent-snippets/tests/campaign-form-isolation.php
node site-code/campaign-components/prepare.test.mjs
node site-code/fluent-snippets/tests/checkout-labels.test.js
php site-code/fluent-snippets/tests/featured-content-tests.php
php site-code/fluent-snippets/tests/featured-eligibility.php
node site-code/featured/preview.mjs check
php site-code/fluent-snippets/tests/featured-updater-tests.php
php site-code/fluent-snippets/tests/broadcast-editor.php
php site-code/fluent-snippets/tests/local-public-search.php
node site-code/fluent-snippets/tests/category-filters.test.js
python3 -B site-code/discovery/test_search.py
php site-code/programmes/test.php
php site-code/programmes/ballot-test.php
python3 -B site-code/dashboard/test_member_portal.py
php site-code/competitions/test.php
php site-code/fluent-snippets/tests/local-calendar.php
python3 site-code/discovery/test_calendar.py
php site-code/runtime-tests/tests/run-event-consumer-6c-qa-tests.php
php site-code/runtime-tests/tests/run-event-participation-qa-cleanup-tests.php
php site-code/runtime-tests/tests/run-event-participation-qa-setup-tests.php
php site-code/runtime-tests/tests/run-product-contribution-qa-setup-tests.php
php site-code/runtime-tests/tests/run-product-contribution-qa-cleanup-tests.php
php site-code/runtime-tests/tests/run-product-contribution-qa-platform-core-integrity-tests.php
php site-code/runtime-tests/tests/run-runtime-mutation-core-tests.php
php site-code/runtime-tests/tests/run-runtime-mutation-session-tests.php
php site-code/runtime-tests/tests/run-synthetic-request-containment-tests.php
php site-code/runtime-tests/tests/run-runtime-mutation-policy-tests.php
php site-code/runtime-tests/tests/run-bricks-tree-writer-tests.php
php site-code/runtime-tests/tests/run-vgn64-reader-tests.php
php site-code/runtime-tests/tests/run-vgn86-recovery-tests.php
php site-code/bin/tests/test-person-publication-source-policy.php
python3 site-code/runtime-tests/tests/test_fcm_self_featured_integration.py
python3 site-code/runtime-tests/tests/test_platform_core_deployment.py
php site-code/bin/check-runtime-mutation-policy.php
php site-code/bin/check-person-publication-source.php

tracked_inventory="$(mktemp)"
trap 'rm -f "$tracked_inventory"' EXIT
git ls-files -z > "$tracked_inventory"
mapfile -d '' tracked_files < "$tracked_inventory"
php_files=()
json_files=()
python_files=()
shell_files=()

for file in "${tracked_files[@]}"; do
  case "$file" in
    *.php) php_files+=("$file") ;;
    *.json) json_files+=("$file") ;;
    *.py) python_files+=("$file") ;;
    *.sh|*.bash) shell_files+=("$file") ;;
    *)
      filename="${file##*/}"
      if [[ "$filename" != *.* && -f "$file" ]]; then
        first_line=''
        IFS= read -r first_line < "$file" || true
        if [[ "$first_line" =~ ^\#\!.*(/|[[:space:]])(ba)?sh([[:space:]]|$) ]]; then
          shell_files+=("$file")
        fi
      fi
      ;;
  esac
done

for file in "${php_files[@]}"; do
  php -l "$file"
done

for file in "${json_files[@]}"; do
  python3 -c 'import json, sys; json.load(open(sys.argv[1], encoding="utf-8"))' "$file"
done

for file in "${python_files[@]}"; do
  python3 -c 'import ast, pathlib, sys; ast.parse(pathlib.Path(sys.argv[1]).read_text(encoding="utf-8"), filename=sys.argv[1])' "$file"
done

for file in "${shell_files[@]}"; do
  bash -n "$file"
  shellcheck "$file"
done

git apply --unidiff-zero --whitespace=nowarn --check --directory=voelgoed-platform-core site-code/voelgoed-platform-core/integration.patch
python3 site-code/bin/check-platform-core-build.py --ref HEAD
