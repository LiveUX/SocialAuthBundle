# SocialAuthBundle Security and Quality Audit - v25

- **Audit date:** 2026-12-29
- **Scope:** Fresh read-only review of `src/`, `config/`, `templates/`, `tests/`, `composer.json`, `README.md`, the complete current Git diff, and prior audit reports.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v24.md` are present and were reviewed.
- **Restriction:** No bundle source, configuration, test, Composer, README, or existing report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local review only; no live provider integration, production proxy/trusted-host or logging review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already documented in v1-v23 were not repeated. Only genuinely new, independently evidenced findings are reportable here.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The current implementation and working-tree diff were independently re-read for security vulnerabilities and exploits, correctness bugs, error handling, performance/availability, dead code, and edge cases. Every concern that could be substantiated was already represented by the prior audit series. The current diff likewise contains previously audited hardening and behavior changes, including bounded Facebook `signed_request` input, disabled outbound redirects, generic provider errors, strict provider email checks, multi-tab OAuth state storage, and checked passwordless cache writes; none establishes a distinct v25 finding.

This conclusion is based on direct comparison with all available reports (v1-v24) plus the source/config/tests/docs and current Git diff.

## Areas rechecked without new findings

- **OAuth/session security:** `src/Service/SocialAuthManager.php:37-274` was checked for provider lookup, duplicate names, dynamic configuration, callback URL generation, state generation/expiry/consumption, multi-tab eviction, callback error ordering, PKCE, nonce hand-off, and malformed/missing callback parameters.
- **Provider transport and claims:** `src/Provider/AbstractOAuthProvider.php:34-170` and all five provider classes were checked for token/profile requests, URL construction, redirect policy, timeouts, response decoding, bearer-token handling, OIDC claim and nonce processing, provider identifiers, email normalization, scopes, and provider-specific edge cases.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-90` and `src/Provider/FacebookProvider.php` were checked for method/route handling, size limits, signature validation, malformed payloads, user ID extraction, replay behavior, and host-handler delegation.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:26-178` was checked for input normalization and bounds, cache keys, OTP generation/expiry/attempts, cache-save failures, magic-token consumption, challenge replacement, rollback, and concurrent-cache behavior.
- **Configuration/wiring:** `src/DependencyInjection/Configuration.php`, `src/SocialAuthBundle.php`, `config/services.php`, and `config/routes.php` were checked for runtime dependency requirements, optional services, provider registration, route constraints, configuration invariants, and disabled-provider behavior.
- **Models/API and data handling:** `src/Model/*` and `src/Contract/*` were checked for serialization, `rawClaims`, public API behavior, and apparent dead code. No code could safely be classified as dead merely because it lacks an internal caller; these are host-application-facing APIs.
- **Tests, documentation, metadata, and diff:** `tests/Unit/SocialAuthBundleTest.php`, `composer.json`, `README.md`, templates, and every uncommitted change were checked for new regressions, dependency/metadata errors, documentation mismatches, performance implications, and test gaps. Any such concerns are already prior-report material or require integration/production evidence that is unavailable here.

## Prior findings deliberately not repeated

The review again encountered only topics already documented in the available audit series: incomplete OIDC/JWT signature/time and claim validation; callback-origin and trusted-proxy assumptions; account linking and email-trust policy; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, key canonicalization, challenge rotation, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile serialization; response/body and timeout controls; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns.

These remain applicable prior findings and are intentionally omitted as v25 findings. Re-reporting them would violate the requested non-repetition rule.

## Verification boundaries

- No source, configuration, test, Composer file, README, or template was changed. This report was updated only to include the subsequently available v24 report in its comparison scope.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion does not assert that prior findings are fixed; it means this review found no additional issue eligible for reporting under the non-repetition rule.
