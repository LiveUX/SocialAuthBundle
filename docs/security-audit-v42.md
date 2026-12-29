# SocialAuthBundle Security and Quality Audit — v42

- **Audit date:** 2026-12-29
- **Scope:** Read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, all available prior audit reports, and the complete current Git diff.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v41.md` were all present and reviewed.
- **Restriction:** No source, configuration, test, Composer file, README, or existing report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local review only; no live provider integration, production proxy/trusted-host/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test was performed.
- **Reporting rule:** Findings already documented in v1-v41 are not repeated. Only genuinely new, independently evidenced findings are reportable here.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The current implementation and complete working-tree diff were independently reviewed for performance, security vulnerabilities and exploits, correctness bugs, error handling, availability/resource issues, dead code, and edge cases. Every concern that could be substantiated was already represented in v1-v41, or requires host-application or production evidence unavailable in this repository. Reporting any of those concerns here would duplicate an existing finding.

Accordingly, v42 has no new finding to assign a severity, impact, exact evidence, or recommendation. This conclusion does **not** mean prior findings are fixed.

## Evidence rechecked without new findings

- **OAuth/session flow:** `src/Service/SocialAuthManager.php:16-274` was reviewed for provider lookup and registration, static/dynamic configuration resolution, callback URL generation, state generation, bounded multi-tab state storage and eviction, expiry, single-use state consumption, callback error ordering, PKCE/nonce hand-off, malformed parameters, and provider-call failures. The observed callback-origin/trusted-proxy, dynamic-configuration, duplicate-provider, state/retry, route/provider, PKCE/nonce, and OIDC/claim concerns are prior-report material.
- **Provider transport and identity handling:** `src/Provider/AbstractOAuthProvider.php:13-172` and all provider implementations under `src/Provider/` were checked for URL construction, bearer-token transport, timeout/deadline and redirect policy, response decoding/schema behavior, OIDC claim processing, issuer/audience/nonce behavior, provider identifiers, email normalization/verification, scopes, and provider-specific edge cases. Existing JWT/OIDC, token-transport, response-size/schema, compatibility, PKCE/nonce, email-trust, and error-classification findings are already documented.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-91` and `src/Provider/FacebookProvider.php:103-152` were checked for request-size limits, parsing, HMAC validation, payload shape and `user_id` handling, replay/freshness, error responses, and host-handler delegation. Signed-request replay, validation, and error-contract concerns are prior findings.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:14-179` was reviewed for normalization, input bounds, cache-key construction, challenge replacement, OTP attempts and expiry, cache-save failure handling, magic-token consumption, rollback, and concurrent-cache behavior. Existing passwordless abuse/rate-limit, input, atomicity, token lifecycle, key-canonicalization, and rollback-ownership topics are covered by earlier reports.
- **Configuration and wiring:** `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php:27-111`, `config/services.php:21-83`, `config/routes.php:8-22`, and `composer.json:1-64` were reviewed for dependency metadata, optional services, provider instantiation/tagging, route constraints, configuration invariants, disabled-provider behavior, package metadata, and provider registration. Existing dependency/container, configuration-schema, route/provider, metadata, and compatibility findings were not repeated.
- **Models, contracts, tests, documentation, performance, and dead code:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php`, `README.md`, and all available reports were reviewed for serialization behavior, public API/dead-code claims, regression gaps, documentation mismatches, resource use, and performance. No public host-facing API can safely be classified as dead solely because it lacks an in-bundle caller, and no distinct new issue was substantiated.

## Current Git diff review

The complete current diff was re-read. It contains the `ext-mbstring` declaration; bounded Facebook `signed_request` input; disabled outbound redirects; generic provider transport/token errors; stricter provider email-verification handling; bounded multi-tab OAuth state; checked passwordless challenge writes with rollback; and associated tests/documentation changes. These changes and their remaining limitations are already analyzed by the prior audit series and do not establish a distinct v42 finding.

## Prior findings deliberately not repeated

The review again encountered only previously documented topics: incomplete OIDC/JWT signature, time, and claim validation; callback-origin and trusted-proxy assumptions; account-linking and email trust; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, rate limiting, input bounds, cache atomicity, token consumption, challenge rotation, key canonicalization, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile serialization; response limits and timeout/redirect behavior; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns. These remain applicable prior findings and are intentionally omitted as v42 findings.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion is limited to independently evidenced issues discoverable in this repository and current diff under the requested non-repetition rule.
