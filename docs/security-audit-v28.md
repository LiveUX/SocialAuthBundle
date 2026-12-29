# SocialAuthBundle Security and Quality Audit - v28

- **Audit date:** 2026-12-29
- **Scope:** Read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, templates, the complete current Git diff, and prior audit reports.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v27.md` are present and were compared.
- **Restriction:** No source, configuration, test, Composer, README, template, or existing report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local audit only; no live provider integration, production proxy/trusted-host/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already documented in v1-v26 were not repeated. Only genuinely new, independently evidenced findings are reportable.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The review did not establish an additional security vulnerability or exploit, correctness bug, error-handling defect, performance/availability issue, dead-code finding, or independently separable edge case that was not already represented in v1-v26. The absence of v27 means only that that report could not be compared; it does not create evidence of a new finding.

## Evidence rechecked without new findings

- **OAuth/session flow:** `src/Service/SocialAuthManager.php:37-274` was reviewed for provider registration and lookup, dynamic configuration, callback URL generation, PKCE/nonce state, bounded multi-tab session state, state expiry and consumption, callback error ordering, malformed callback parameters, and failures before/after provider requests. The observed callback-origin, dynamic-configuration, duplicate-provider, state/retry, route/provider, and OIDC/claim concerns are already prior-report material.
- **Provider transport and claims:** `src/Provider/AbstractOAuthProvider.php:34-172` and `src/Provider/{Google,Facebook,LinkedIn,Microsoft,Apple}Provider.php` were reviewed for token/profile URL construction, bearer-token handling, timeout/deadline and redirect policy, response decoding, OIDC claims and nonce behavior, provider identity, email normalization/verification, scopes, and provider-specific behavior. The observed JWT/OIDC, response-size/schema, token transport, PKCE/nonce, compatibility, and error-classification topics were previously documented.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-90` and `src/Provider/FacebookProvider.php:103-152` were reviewed for request-size limits, parsing, HMAC validation, payload validation, replay/freshness, user-ID handling, and host-handler delegation. The remaining signed-request replay, validation, and error-contract concerns are prior findings.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:26-179` was reviewed for normalization, challenge replacement, cache-key construction, OTP attempts, expiry, cache-save failures, magic-token consumption, rollback, and concurrent-cache behavior. The observed input, abuse/rate-limit, atomicity, token-lifecycle, key-canonicalization, and rollback topics are already covered by earlier reports.
- **Configuration and wiring:** `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php:27-111`, `config/services.php:21-82`, `config/routes.php:8-21`, and `composer.json:24-48` were reviewed for dependency metadata, provider instantiation/tagging, optional services, route constraints, configuration invariants, disabled-provider behavior, and package metadata. Existing dependency/container, metadata, configuration-schema, route, and provider-registration findings were not repeated.
- **Models, API, tests, documentation, and performance:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php:26-314`, `README.md`, templates, and the complete diff were reviewed for serialization behavior, public API/dead-code claims, regression risks, test gaps, documentation mismatches, resource use, and performance. No public host-facing API could be safely classified as dead solely because it lacks an in-bundle caller, and no new issue distinct from the prior reports was substantiated.

## Current Git diff review

The current diff was re-read in full. It includes bounded Facebook `signed_request` input, disabled outbound redirects, generic provider transport/token errors, strict provider email-verification checks, multi-tab OAuth state storage and eviction, checked passwordless cache writes with rollback, the `ext-mbstring` requirement, and associated tests/documentation changes. These changes and their remaining limitations are already analyzed in the prior audit series and do not establish a distinct v28 finding.

## Prior findings deliberately not repeated

The review again encountered only previously documented topics: incomplete OIDC/JWT signature, time, and claim validation; callback-origin and trusted-proxy assumptions; account-linking and email-trust policy; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, challenge rotation, key canonicalization, and rollback; dynamic configuration and duplicate providers; raw claims and profile serialization; response limits and timeout/redirect behavior; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns.

These remain applicable prior findings and are intentionally omitted as v28 findings.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README, template, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion does not mean prior findings are fixed; it means this fresh review found no additional finding eligible for reporting under the requested non-repetition rule.
