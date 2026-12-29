# SocialAuthBundle Security and Quality Audit - v38

- **Audit date:** 2026-12-29
- **Scope:** Read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, available audit documentation, and the complete current Git diff.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v37.md` are present and were reviewed.
- **Restriction:** No source, configuration, test, Composer file, README, or existing report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local review only; no live provider integration, production proxy/trusted-host/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already represented in the available prior reports were not repeated. Only genuinely new, independently evidenced findings are reportable.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The current implementation and uncommitted working-tree diff were independently reviewed for performance, security vulnerabilities and exploits, correctness bugs, error handling, availability/resource issues, dead code, and edge cases. Every concern that could be substantiated was already represented in v1-v37, or would require host-application or production evidence unavailable in this repository. No additional issue can be reported without repeating an earlier finding.

## Evidence rechecked without new findings

- **OAuth/session flow:** `src/Service/SocialAuthManager.php:16-274` was reviewed for provider lookup, static and dynamic configuration resolution, callback URL generation, state generation, bounded multi-tab state storage and eviction, expiration, single-use consumption, callback error ordering, PKCE/nonce hand-off, malformed parameters, and provider-call failures. The observed callback-origin/trusted-proxy, dynamic-configuration, duplicate-provider, state/retry, route/provider, PKCE/nonce, and OIDC/claim concerns are prior-report material.
- **Provider transport and identity handling:** `src/Provider/AbstractOAuthProvider.php:13-172` and all five provider implementations were reviewed for token/profile URL construction, bearer-token handling, timeout and maximum duration, redirect policy, response decoding/schema behavior, OIDC claim processing, issuer/audience/nonce behavior, provider identifiers, email normalization/verification, scopes, and provider-specific edge cases. Existing JWT/OIDC, token-transport, response-size/schema, compatibility, PKCE/nonce, and error-classification findings are already documented.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-90` and `src/Provider/FacebookProvider.php:103-152` were reviewed for request-size limits, parsing, HMAC validation, payload shape and `user_id` handling, replay/freshness, and host-handler delegation. The remaining signed-request replay, validation, and error-contract topics are prior findings.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:14-179` was reviewed for normalization, input bounds, cache-key construction, challenge replacement, OTP attempts and expiration, cache-save failure handling, magic-token consumption, rollback, and concurrent-cache behavior. The observed passwordless abuse/rate-limit, input, atomicity, token lifecycle, key-canonicalization, and rollback-ownership topics are covered by earlier reports.
- **Configuration and wiring:** `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php:27-111`, `config/services.php:21-83`, `config/routes.php:8-22`, and `composer.json:1-54` were reviewed for dependency metadata, optional services, provider instantiation/tagging, route constraints, configuration invariants, disabled-provider behavior, package metadata, and provider registration. Existing dependency/container, configuration-schema, route/provider, metadata, and compatibility findings were not repeated.
- **Models, contracts, tests, documentation, performance, and dead code:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php:26-314`, `README.md`, and the available documentation were reviewed for serialization behavior, public API/dead-code claims, regression gaps, documentation mismatches, resource use, and performance. No public host-facing API can safely be classified as dead solely because it lacks an in-bundle caller, and no distinct new issue was substantiated.

## Current Git diff review

The complete current diff was re-read. It contains the `ext-mbstring` requirement; bounded Facebook `signed_request` input; disabled outbound redirects; generic provider transport/token errors; stricter email-verification handling; bounded multi-tab OAuth state; checked passwordless cache writes with rollback; and associated tests/documentation changes. These changes and their remaining limitations are already analyzed in the prior audit series and do not establish a distinct v38 finding.

## Prior findings deliberately not repeated

The review again encountered only previously documented topics: incomplete OIDC/JWT signature, time, and claim validation; callback-origin and trusted-proxy assumptions; account-linking and email-trust policy; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, challenge rotation, key canonicalization, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile serialization; response limits and timeout/redirect behavior; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns.

These remain applicable prior findings and are intentionally omitted as v38 findings.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion does not mean prior findings are fixed; it means this fresh review found no additional finding eligible for reporting under the requested non-repetition rule among the available reports.
