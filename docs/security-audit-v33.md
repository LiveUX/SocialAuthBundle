# SocialAuthBundle Security and Quality Audit - v33

- **Audit date:** 2026-12-29
- **Scope:** Read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, all available audit reports, and the complete current Git diff.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v32.md`; all 32 reports are present in the workspace.
- **Restriction:** No bundle source, configuration, tests, Composer files, README, or existing report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local review only; no live provider integration, production proxy/trusted-host/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already represented in v1-v32 were not repeated. Only genuinely new, independently evidenced findings are reportable.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The implementation and current working-tree diff were independently re-read for security vulnerabilities and exploits, correctness bugs, error handling, performance or availability issues, dead code, and edge cases. Every concern that could be substantiated was already covered by v1-v32, or would require host-application or production evidence that is not present in this repository. No additional issue can be reported without repeating an earlier finding.

## Evidence rechecked without new findings

- **OAuth/session flow:** `src/Service/SocialAuthManager.php:37-274` was reviewed for provider registration and lookup, static and dynamic configuration resolution, callback URL generation, state/PKCE/nonce creation, bounded multi-tab state storage and eviction, expiry, single-use state consumption, callback error ordering, malformed parameters, and provider-call failures. The observed callback-origin/trusted-proxy, dynamic-configuration, duplicate-provider, state/retry, route/provider, PKCE/nonce, and OIDC/claim concerns are prior-report material.
- **Provider transport and identity handling:** `src/Provider/AbstractOAuthProvider.php:13-172` and the five provider implementations were reviewed for token/profile URL construction, bearer-token handling, timeout and maximum duration, redirect policy, response decoding/schema behavior, issuer/audience/nonce handling, provider identifiers, email normalization/verification, scopes, and provider-specific edge cases. Existing JWT/OIDC, transport, response-size/schema, PKCE/nonce, compatibility, and error-classification findings are already documented.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-90` and `src/Provider/FacebookProvider.php:103-152` were checked for request-size limits, parsing, HMAC validation, payload shape and `user_id` handling, replay/freshness, and host-handler delegation. The remaining signed-request replay, validation, and error-contract topics are prior findings.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:26-179` was reviewed for normalization, input bounds, cache-key construction, challenge replacement, OTP attempts and expiry, cache-save failure handling, magic-token consumption, rollback, and concurrent-cache behavior. The observed passwordless abuse/rate-limit, input, atomicity, token lifecycle, key-canonicalization, and rollback topics are covered by prior reports.
- **Configuration and wiring:** `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php:27-111`, `config/services.php:21-83`, `config/routes.php`, and `composer.json` were reviewed for dependency metadata, provider instantiation/tagging, optional services, route constraints, configuration invariants, disabled-provider behavior, package metadata, and provider registration. Existing dependency/container, configuration-schema, route/provider, metadata, and compatibility findings were not repeated.
- **Models, contracts, tests, documentation, and performance:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php`, `README.md`, and the full documentation/diff set were reviewed for serialization behavior, public API/dead-code claims, regression gaps, documentation mismatches, resource use, and performance. No public host-facing API can safely be classified as dead solely because it lacks an in-bundle caller, and no distinct new issue was substantiated.

## Current Git diff review

The current diff was re-read in full. It contains the `ext-mbstring` requirement; bounded Facebook `signed_request` input; disabled outbound redirects; generic provider transport/token errors; stricter email-verification handling; bounded multi-tab OAuth state; checked passwordless cache writes with rollback; and associated tests/documentation changes. These changes and their remaining limitations are already analyzed by the prior audit series and do not establish a distinct v33 finding.

## Prior findings deliberately not repeated

The review again encountered only previously documented topics: incomplete OIDC/JWT signature, time, and claim validation; callback-origin and trusted-proxy assumptions; account linking and email-trust policy; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, challenge rotation, key canonicalization, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile serialization; response limits and timeout/redirect behavior; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns.

These remain applicable prior findings and are intentionally omitted as v33 findings.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion does not mean prior findings are fixed; it means this fresh review found no additional finding eligible for reporting under the requested non-repetition rule among the available reports.
