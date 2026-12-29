# SocialAuthBundle Security and Quality Audit - v30

- **Audit date:** 2026-12-29
- **Scope:** Read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, documentation, the complete current Git diff, and prior audit reports available in the workspace.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v29.md` were present and reviewed.
- **Restriction:** No bundle source, configuration, tests, Composer files, README, or existing audit report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local review only; no live provider integration, production proxy/trusted-host/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already documented in the available reports are intentionally not repeated. Only a genuinely new, independently evidenced finding is reportable.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The current implementation and complete working-tree diff were independently re-read for security vulnerabilities and exploits, correctness bugs, error handling, performance and availability, dead code, and edge cases. Every concern that could be substantiated was already covered by the available v1-v26 audit series. No additional issue could be separated without restating an earlier finding.

## Areas rechecked without new findings

- **OAuth/session flow:** `src/Service/SocialAuthManager.php:16-274` was reviewed for provider lookup and registration, dynamic configuration, callback URL generation, state generation/expiry/consumption, multi-tab state eviction, PKCE/nonce hand-off, callback error ordering, malformed parameters, and retry behavior. The observed state, callback-origin, dynamic-configuration, duplicate-provider, route/provider, and OIDC/claim concerns are prior-report material.
- **Provider transport and identity claims:** `src/Provider/AbstractOAuthProvider.php:13-172` and all five provider implementations were reviewed for token/profile URL construction, bearer-token handling, timeout/deadline and redirect policy, response decoding/schema behavior, issuer/audience/nonce checks, provider identifiers, email normalization, scopes, and provider-specific edge cases. Existing JWT/OIDC, token transport, response-size/schema, PKCE/nonce, email-claim typing, compatibility, and error-classification concerns are already documented.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-90` and `src/Provider/FacebookProvider.php:103-152` were checked for request size, encoding and JSON parsing, HMAC validation, payload/user-ID handling, replay/freshness, and host-handler delegation. The remaining signed-request replay, validation, and error-contract concerns are prior findings.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:14-179` was reviewed for normalization, input limits, cache keys, challenge replacement, OTP attempt accounting, expiry, save failures, magic-token consumption, rollback, and concurrent-cache behavior. The observed input, abuse/rate-limit, atomicity, token lifecycle, key-canonicalization, and rollback topics are already covered by earlier reports.
- **Configuration and wiring:** `src/DependencyInjection/Configuration.php:12-125`, `src/SocialAuthBundle.php:27-111`, `config/services.php:21-82`, `config/routes.php:5-21`, and `composer.json` were reviewed for dependency metadata, provider instantiation/tagging, optional services, route constraints, configuration invariants, disabled-provider behavior, and package metadata. Existing dependency/container, metadata, configuration-schema, route, and provider-registration findings were not repeated.
- **Models, API, tests, documentation, and diff:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php`, `README.md`, templates/docs, and every uncommitted change were reviewed for serialization behavior, public API/dead-code claims, regression risks, test gaps, documentation mismatches, resource use, and performance. No public host-facing API could be classified as dead solely because it lacks an in-bundle caller, and no new issue distinct from the prior reports was substantiated.

## Current Git diff review

The current diff was re-read in full. It includes bounded Facebook `signed_request` input, disabled outbound redirects, generic provider transport/token errors, strict provider email-verification checks, multi-tab OAuth state storage and eviction, checked passwordless cache writes with rollback, the `ext-mbstring` requirement, and associated tests/documentation changes. These changes and their remaining limitations were already analyzed in the prior audit series and do not establish a distinct v30 finding.

## Prior findings deliberately not repeated

The review again encountered only previously documented topics: incomplete OIDC/JWT signature, time, and claim validation; callback-origin and trusted-proxy assumptions; account linking and email trust; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, challenge rotation, key canonicalization, and rollback; dynamic configuration and duplicate providers; raw claims and profile serialization; response limits and timeout/redirect behavior; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns.

These remain applicable prior findings and are intentionally omitted as v30 findings. Reports v27-v29 are now present and were included in the comparison scope.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README, template, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion does not mean prior findings are fixed; it means this fresh review found no additional finding eligible for reporting under the requested non-repetition rule among the available reports.
