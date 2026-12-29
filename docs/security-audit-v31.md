# SocialAuthBundle Security and Quality Audit - v31

- **Audit date:** 2026-12-29
- **Scope:** Read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, templates, the complete current Git diff, and prior security-audit reports.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v30.md` are present and were reviewed.
- **Restriction:** No bundle source, configuration, test, Composer file, README, template, or existing report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local audit only; no live provider integration, production proxy/trusted-host/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already documented in the available prior reports were not repeated. Only genuinely new, independently evidenced findings are reportable.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The current implementation and uncommitted working-tree diff were independently reviewed for security vulnerabilities and exploits, correctness bugs, error-handling defects, performance or availability problems, dead code, and edge cases. Every concern that could be substantiated was already represented in v1-v30, or would require host-application or production evidence unavailable in this repository.

## Evidence rechecked without new findings

- **OAuth authorization and callback flow:** `src/Service/SocialAuthManager.php:37-274` was checked for provider registration and configuration resolution, callback URL generation, state creation, bounded multi-tab session state, expiry and consumption, callback error ordering, malformed parameters, PKCE/nonce hand-off, and failures before and after provider calls. The observed callback-origin, trusted-proxy, dynamic-configuration, duplicate-provider, state/retry, route/provider, PKCE/nonce, and OIDC/claim concerns are prior-report material.
- **Provider transport and identity handling:** `src/Provider/AbstractOAuthProvider.php:13-172` and all provider implementations were checked for token/profile URL construction, bearer-token handling, timeout/deadline and redirect policy, response decoding, OIDC claim processing, issuer/audience/nonce behavior, provider identifiers, email normalization/verification, scopes, and provider-specific edge cases. Existing JWT/OIDC, token-transport, response-size/schema, compatibility, and error-classification findings were not repeated.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-90` and `src/Provider/FacebookProvider.php:103-152` were checked for request size, parsing, HMAC validation, payload shape, replay/freshness, `user_id` handling, and host-handler delegation. Existing signed-request replay, validation, and error-contract concerns remain prior findings.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:26-179` was checked for normalization, input bounds, cache-key construction, challenge replacement, OTP attempts and expiry, cache-save failures, magic-token consumption, rollback, and concurrent-cache behavior. Existing passwordless abuse/rate-limit, input, atomicity, token lifecycle, key-canonicalization, and rollback-ownership topics cover the observed behavior.
- **Configuration and wiring:** `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php:27-111`, `config/services.php:21-83`, `config/routes.php:8-22`, and `composer.json:1-54` were reviewed for dependency metadata, optional services, provider instantiation/tagging, route constraints, configuration invariants, disabled-provider behavior, package metadata, and provider registration. Existing dependency/container, configuration-schema, route/provider, metadata, and compatibility findings were not repeated.
- **Models, contracts, tests, documentation, and performance:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php`, `README.md`, templates, and the full diff were reviewed for serialization behavior, public API/dead-code claims, regression gaps, documentation mismatches, resource use, and performance. No public host-facing API can safely be classified as dead solely because it lacks an in-bundle caller, and no distinct new issue was substantiated.

## Current Git diff review

The current diff was re-read in full. It contains the `ext-mbstring` requirement; bounded Facebook `signed_request` input; disabled outbound redirects; generic provider transport/token errors; stricter email-verification handling; bounded multi-tab OAuth state; checked passwordless cache writes with rollback; and associated tests/documentation changes. These changes and their remaining limitations are already analyzed in the prior audit series and do not establish a distinct v31 finding.

## Prior findings deliberately not repeated

The review again encountered only previously documented topics: incomplete OIDC/JWT signature, time, and claim validation; callback-origin and trusted-proxy assumptions; account-linking and email-trust policy; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, challenge rotation, key canonicalization, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile serialization; response limits and timeout/redirect behavior; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns.

These remain applicable prior findings and are intentionally omitted as v31 findings.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README, template, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion does not mean prior findings are fixed; it means this fresh review found no additional finding eligible for reporting under the requested non-repetition rule.
