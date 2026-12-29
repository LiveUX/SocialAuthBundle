# SocialAuthBundle Security and Quality Audit - v27

- **Audit date:** 2026-12-29
- **Scope:** Read-only review of the current `src/`, `config/`, `tests/`, `composer.json`, `README.md`, templates/docs, the complete current Git diff, and prior audit reports.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v26.md` are present and were reviewed.
- **Restriction:** No bundle source, configuration, test, Composer, README, or existing report was modified. This report is the only file created by this audit.
- **Assessment type:** Static local audit only; no live provider integration, production proxy/trusted-host/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already documented in v1-v25 were excluded. Only a genuinely new, independently evidenced finding is reportable here.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The current implementation and uncommitted working-tree diff were independently re-read for security vulnerabilities, exploits, correctness bugs, error handling, performance/availability, dead code, and edge cases. Every concern that could be substantiated was already represented by the prior audit series, or would require host-application/production evidence that is not available in this repository. No additional reportable issue could be separated without repeating an earlier finding.

## Areas rechecked without new findings

- **OAuth authorization and callback state:** `src/Service/SocialAuthManager.php:16-274` was checked for provider lookup, dynamic configuration, callback URL generation, state generation/expiry/consumption, multi-tab eviction, callback error ordering, PKCE/nonce hand-off, and malformed callback parameters. Existing callback-origin, state/retry, dynamic-config, duplicate-provider, PKCE/nonce, and OIDC findings are prior-report material.
- **Provider transport and identity claims:** `src/Provider/AbstractOAuthProvider.php:13-172` and all provider classes were checked for URL construction, token/profile requests, redirect policy, timeouts, response decoding, bearer-token handling, issuer/audience/nonce behavior, provider identifiers, email verification, scopes, and provider-specific edge cases. Existing JWT/OIDC, token exposure, response-size, timeout, compatibility, and claim-consistency findings are not new.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-93` and `src/Provider/FacebookProvider.php:99-151` were checked for method/route handling, signed-request size and decoding, HMAC validation, payload shape, user ID handling, replay behavior, and host-handler delegation. Existing signed-request replay, validation, error-contract, and data-deletion findings are deliberately not repeated.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:14-179` was checked for normalization, input bounds, cache-key construction, OTP generation/attempts/expiry, save failures, magic-token consumption, challenge replacement, rollback, and concurrent-cache behavior. Existing passwordless abuse, input, rate-limit, atomicity, cache-key, token lifecycle, and rollback findings cover the observed concerns.
- **Configuration and service wiring:** `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php:27-111`, `config/services.php`, `config/routes.php`, and `composer.json` were checked for runtime dependencies, optional services, provider instantiation/tagging, route constraints, configuration invariants, disabled-provider behavior, and metadata. Existing dependency/container, metadata, route/provider, and configuration findings are prior material.
- **Models, contracts, tests, documentation, and diff:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php`, `README.md`, templates, and every uncommitted change were reviewed for serialization mistakes, public API/dead-code concerns, regression gaps, documentation inconsistencies, and resource behavior. No new issue was independently established; host-facing APIs were not classified as dead solely because they lack an in-bundle caller.

## Current diff assessment

The diff was rechecked, including the bounded Facebook `signed_request` input in `src/Controller/SocialAuthController.php:66-68` and `src/Provider/FacebookProvider.php:106-108`, disabled outbound redirects and generic transport errors in `src/Provider/AbstractOAuthProvider.php:46-98`, stricter provider email-verification handling, multi-tab OAuth state storage in `src/Service/SocialAuthManager.php:140-174`, checked passwordless challenge writes in `src/Service/PasswordlessService.php:42-57`, Composer's `ext-mbstring` declaration, and the added unit tests. These changes and their remaining limitations are already covered by earlier reports and do not establish a distinct v27 finding.

## Prior findings deliberately not repeated

The review again encountered only previously documented topics: incomplete OIDC/JWT signature, time, and claim validation; callback-origin and trusted-proxy assumptions; account-linking and email-trust policy; provider-specific PKCE/nonce/scope and claim consistency; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, key canonicalization, challenge rotation, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile serialization; response/body and timeout controls; route/provider policy; provider compatibility and error classification; dependency/container wiring; package metadata and documentation; tests/CI; general performance/telemetry; and API/dead-code concerns.

These remain applicable prior findings and are intentionally omitted as v27 findings. Re-reporting them would violate the non-repetition requirement.

## Verification boundaries

- No source, configuration, test, Composer file, README, template, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- The no-new-finding conclusion does not assert that prior findings are fixed; it means this fresh review found no additional issue eligible for reporting under the requested comparison rule.
