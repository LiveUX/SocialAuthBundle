# SocialAuthBundle Security and Quality Audit - v26

- **Audit date:** 2026-12-29
- **Scope:** Read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, documentation, the complete current Git diff, and `docs/security-audit-v1.md` through `docs/security-audit-v25.md`.
- **Prior reports compared:** All versions v1-v25 are present in the workspace and were reviewed.
- **Restriction:** No source, configuration, test, Composer, README, or existing audit report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local audit only; no live provider integration, production proxy/trusted-host/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Previously documented findings are intentionally not repeated. Only a genuinely new, independently evidenced finding is reportable.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

No additional security vulnerability or exploit, correctness bug, error-handling defect, performance/availability issue, dead-code finding, or independently separable edge case could be established without repeating a finding already documented in v1-v25.

## Evidence rechecked without new findings

- **OAuth/session flow:** `src/Service/SocialAuthManager.php:37-274` was reviewed for provider registration and lookup, dynamic configuration, callback URL generation, PKCE/nonce state, bounded multi-tab state storage, expiration and state consumption, callback error ordering, malformed callback parameters, and failures before/after redirect generation. The observed state, retry, callback-origin, dynamic-configuration, duplicate-provider, route/provider, and OIDC/claim concerns are prior-report material.
- **Provider transport and claims:** `src/Provider/AbstractOAuthProvider.php:34-172` and all provider implementations were reviewed for token/profile URL construction, bearer-token handling, timeout/deadline and redirect policy, response decoding/schema behavior, OIDC claim and nonce handling, provider identifiers, email normalization, scopes, and provider-specific behavior. The observed JWT/OIDC, token transport, response-size/schema, PKCE/nonce, compatibility, and error-classification concerns are already covered by earlier reports.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-90` and `src/Provider/FacebookProvider.php:103-152` were reviewed for request size, parsing, signature validation, payload validation, replay/freshness, user-ID handling, and host-handler delegation. The remaining signed-request, replay, validation, and error-contract topics are prior findings, not v26 findings.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:26-179` was reviewed for normalization, cache keys, challenge replacement, OTP attempts, expiration, save failures, magic-token consumption, rollback, and concurrent cache behavior. The observed input, abuse/rate-limit, atomicity, token lifecycle, key-canonicalization, and rollback topics are already documented.
- **Configuration and wiring:** `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php`, `config/services.php`, `config/routes.php`, and `composer.json` were reviewed for dependency metadata, provider instantiation/tagging, optional services, route constraints, configuration invariants, disabled-provider behavior, and package metadata. Existing dependency/container, metadata, configuration-schema, route, and provider-registration findings were not repeated.
- **Models, API, tests, docs, and diff:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php`, `README.md`, templates/documentation, and every uncommitted change were reviewed for serialization behavior, public API/dead-code claims, regression risks, test gaps, documentation mismatches, resource use, and performance. No public host-facing API could be safely classified as dead solely because it lacks an in-bundle caller, and no new issue distinct from the prior reports was substantiated.

## Current Git diff review

The current diff was re-read in full. It includes bounded Facebook `signed_request` input, disabled outbound redirects, generic provider transport/token errors, strict provider email-verification checks, multi-tab OAuth state storage and eviction, checked passwordless cache writes with rollback, an `ext-mbstring` requirement, and associated tests/documentation changes. These changes and their remaining limitations were already analyzed in the prior audit series and do not establish a distinct v26 finding.

## Prior findings deliberately not repeated

The review again encountered only previously documented topics: incomplete OIDC/JWT signature/time/claim validation; callback-origin and trusted-proxy assumptions; account-linking and email trust; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, challenge rotation, key canonicalization, and rollback; dynamic configuration and duplicate providers; raw claims and profile serialization; response limits and timeout/redirect behavior; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns.

These remain applicable prior findings and are intentionally omitted as v26 findings.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README, template, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion does not mean prior findings are fixed; it means this fresh review found no additional finding eligible for reporting under the requested non-repetition rule.
