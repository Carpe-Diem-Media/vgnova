# Containing synthetic requests on VG Nova LocalWP

[VGN-56](https://app.plane.so/symphony-development/browse/VGN-56) limits testing to the registered `vgnova-local-10039` site. This procedure covers a future, separately approved rehearsal for VISION-09, 10, 14 and 16. The source tests run offline. They confer no authority to install a loader, change a gateway, create records or send traffic.

## NATIVE CAPABILITY REVIEW

WordPress and the installed FluentSMTP implementation both honor a non-null `pre_wp_mail` result. LocalWP routes PHP sendmail to Mailpit, but FluentSMTP can select another transport. WooCommerce checks `woocommerce_webhook_should_deliver` before scheduling delivery and uses the WordPress HTTP API to deliver. A `pre_http_request` error stops that API. The existing email-sync synthetic guard surrounds its own operation and ends when that operation returns. Bricks, ACF and PMPro do not isolate transports.

The [request helper](../../site-code/runtime-tests/synthetic-request-containment.php) uses those hooks for one explicitly marked execution. Treat a blocked call as failure. A producer may schedule a retry after failure. Inspect its scheduling behavior before admitting it. FluentSMTP's SES client and FluentCampaign's messaging drivers can use direct cURL. Neither WordPress HTTP hooks nor a browser interceptor covers those calls. Exclude any path that can invoke them directly until a verified provider-specific sink exists.

## Before the first request

1. Obtain approval for the exact test paths, synthetic identities, temporary files, fixture writes and rollback. Use one [PE-007 coordinator](../architecture/VGNOVA_RUNTIME_MUTATION_COORDINATION_v1.1.0.md) session for the mutation window. Verify the registered root, socket, home and site URL. Record the original file hashes, active plugins, relevant non-secret settings and queue fingerprints. Never run pending work as a preflight.
2. Check scheduling before WordPress starts. Action Scheduler's runner can remove a legacy no-argument `action_scheduler_run_queue` event or create a missing event with the `WP Cron` argument before the shutdown guard runs. Verify the former is absent and the latter exists. Exclude non-AJAX admin requests that could create the recurring maintenance action or its transient. Hold any request whose bootstrap could create, remove or reschedule shared work. Recheck the schedule and queue fingerprints after each probe.
3. Review the entry path for every document, redirect, AJAX request, REST call and background callback. Use a trusted server-side bootstrap scoped to the test runner. It must define `VGN_SYNTHETIC_REQUEST` as boolean true before bootstrap, load the helper before ordinary plugins and refuse to dispatch if containment cannot be confirmed. Keep the bootstrap outside public control. A query argument, cookie or caller-supplied header must never enable suppression. Do not set a pool-wide flag.
4. Use a fresh browser context that denies all but the approved local requests before navigation. Block service workers and external connections. Verify that each permitted dynamic request reaches the guarded PHP-FPM path. Hold the browser test if any request can reach an unguarded handler.
5. Prove interception with synthetic probes in each execution context before the journey. Check the mail result, HTTP error, webhook enqueue decision and absence of cron or queue dispatch. Never invoke WooCommerce webhook delivery, replay or the async delivery callback against an existing record. Direct delivery bypasses the enqueue check and a blocked request can increment the failure count or disable the webhook. Record counts and outcomes only. Do not record recipients, request bodies, cookies, keys or webhook URLs.

## Background work and rollback

Request hooks expire when the process finishes. A later job does not inherit them. Allow a background test only when it can invoke the exact synthetic callback under the same guard without publishing work to a shared queue. Do not run WP-Cron, drain Action Scheduler, suspend unrelated workers or alter host networking. If a producer can leave an unguarded job, stop before invoking it.

Close the test browser and stop the owned runner before removing containment. Reconcile every synthetic effect against its inventory while the guard remains in place. If unexpected work was queued, stop and escalate with sanitized identifiers. Do not delete or replay jobs. Restore only the approved test files and fixtures under the same coordinator, checking their current hashes before replacement. Verify the original file hashes, normal unmarked hook behavior, plugin and gateway flags and queue changes. Attribute unrelated changes separately. Release the coordinator after recording the result.

Run `php site-code/runtime-tests/tests/run-synthetic-request-containment-tests.php` for offline regression coverage. Browser, PHP-FPM and actual background qualification remain separate checks.
