# SocialAuthBundle Security and Quality Audit - v37

- **Audit date:** 2026-12-29
- **Scope:** Read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, available audit documentation, and the complete current Git diff.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v34.md` are present and were reviewed. `v35` and `v36` were not present in the workspace, so they could not be compared.
- **Restriction:** No bundle source, configuration, test, Composer file, README, or existing report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local review only; no live provider integration, production proxy/trusted-host/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already documented in the available prior reports were not repeated. Only genuinely new, independently evidenced findings are reportable.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The current implementation and uncommitted working-tree diff were independently reviewed for performance, security vulnerabilities and exploits, correctness bugs, error handling, availability, dead code, and edge cases. The concerns that could be substantiated were already represented in v1-v34, or require host-application/production evidence unavailable in this repository. No distinct new finding can be reported without repeating an earlier issue.

## Evidence rechecked without new findings

- **OAuth/session flow:** `src/Service/SocialAuthManager.php:37-274` was reviewed for provider registration and lookup, static/dynamic configuration resolution, callback URL generation, state creation, bounded multi-tab state storage and eviction, expiry, single-use state consumption, callback error ordering, malformed parameters, PKCE/nonce hand-off, and failures before and after provider calls. Callback-origin/trusted-proxy assumptions, dynamic configuration, duplicate providers, state/retry behavior, route/provider policy, PKCE/nonce behavior, and OIDC/claim validation are prior-report material.
- **Provider transport and identity handling:** `src/Provider/AbstractOAuthProvider.php:13-172` and `src/Provider/{Google,Facebook,LinkedIn,Microsoft,Apple}Provider.php` were checked for URL construction, bearer-token handling, timeout/deadline and redirect policy, response decoding, issuer/audience/nonce processing, provider identifiers, email normalization/verification, scopes, and provider-specific edge cases. Existing JWT/OIDC, token transport, response/schema, compatibility, PKCE/nonce, and error-classification findings are not new.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-90` and `src/Provider/FacebookProvider.php:99-152` were checked for request-size handling, parsing, HMAC validation, payload shape and `user_id` handling, replay/freshness, and host-handler delegation. Signed-request replay, validation, and error-contract concerns were already documented.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:26-179` was reviewed for normalization, input bounds, cache-key construction, challenge replacement, OTP attempts and expiration, cache-save failures, magic-token consumption, rollback, and concurrent-cache behavior. Existing passwordless abuse/rate-limit, input, atomicity, token lifecycle, key-canonicalization, and rollback topics are covered by earlier reports.
- **Configuration and wiring:** `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php:27-111`, `config/services.php:21-83`, `config/routes.php:8-22`, and `composer.json:24-48` were reviewed for dependency metadata, provider instantiation/tagging, optional services, route constraints, configuration invariants, disabled-provider behavior, package metadata, and provider registration. Existing dependency/container, configuration-schema, route/provider, metadata, and compatibility findings were not repeated.
- **Models, contracts, tests, documentation, performance, and dead code:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php`, `README.md`, and the available documentation were reviewed for serialization behavior, public API behavior, unused production code, regression gaps, documentation mismatches, resource use, and performance. No public host-facing API can safely be classified as dead solely because it lacks an in-bundle caller, and no distinct new issue was substantiated.

## Current Git diff review

The complete current diff was re-read. It contains the `ext-mbstring` requirement; bounded Facebook `signed_request` input; disabled outbound redirects; generic provider transport/token errors; stricter email-verification handling; bounded multi-tab OAuth state; checked passwordless cache writes with rollback; and associated tests/documentation changes. These changes and their remaining limitations are already analyzed by the prior audit series and do not establish a distinct v37 finding.

## Prior findings deliberately not repeated

The review again encountered only previously documented topics: incomplete OIDC/JWT signature, time, and claim validation; callback-origin and trusted-proxy assumptions; account-linking and email trust; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, challenge rotation, key canonicalization, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile serialization; response limits and timeout/redirect behavior; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns.

These remain applicable prior findings and are intentionally omitted as v37 findings.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion does not mean prior findings are fixed; it means this fresh review found no additional finding eligible for reporting under the requested non-repetition rule among the available reports.
