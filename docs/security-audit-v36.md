# SocialAuthBundle Security and Quality Audit - v36

- **Reporting rule:** Findings already documented in v1-v35 were not repeated. Only genuinely new, independently evidenced findings are reportable in this version.
- **Prior-report inventory:** `docs/security-audit-v1.md` through `docs/security-audit-v35.md` are present and were compared.

## Result

**No genuinely new, independently verifiable findings were identified in this audit.**

The current implementation and complete working-tree diff were independently reviewed for security vulnerabilities and exploits, correctness bugs, error handling, performance and availability, dead code, and edge cases. No issue could be separated reliably from the findings already recorded in v1-v35.

## Evidence rechecked without new findings

- **OAuth/session handling:** `src/Service/SocialAuthManager.php:37-274` was reviewed for provider registration and configuration resolution, callback URL generation, state creation and bounded multi-tab storage, expiry, single-use consumption, callback error ordering, malformed parameters, PKCE/nonce hand-off, and provider-call failures. The observed concerns are covered by earlier reports (including callback-origin/trusted-proxy assumptions, dynamic configuration, duplicate providers, state/retry behavior, route/provider policy, PKCE/nonce behavior, and OIDC claims).
- **Provider transport and identity handling:** `src/Provider/AbstractOAuthProvider.php:13-172` and all provider implementations under `src/Provider/` were reviewed for URL construction, bearer-token transport, timeout/deadline and redirect policy, response decoding, OIDC issuer/audience/nonce processing, provider identifiers, email normalization/verification, scopes, and provider-specific edge cases. Existing JWT/OIDC, token transport, response-size/schema, compatibility, PKCE/nonce, email-trust, and error-classification findings were not repeated.
- **Facebook data deletion:** `src/Controller/SocialAuthController.php:64-91` and `src/Provider/FacebookProvider.php:99-152` were checked for request-size handling, parsing, HMAC validation, payload shape and `user_id`, replay/freshness, error responses, and host-handler delegation. The remaining signed-request replay, validation, and error-contract topics are prior findings.
- **Passwordless lifecycle:** `src/Service/PasswordlessService.php:14-179` was checked for normalization, input bounds, cache-key construction, OTP generation and attempt handling, expiry, save failures, magic-token consumption, challenge replacement, rollback, and concurrent-cache behavior. Existing abuse/rate-limit, input, atomicity, cache-key, token-lifecycle, and rollback-ownership findings are prior report material.
- **Configuration and wiring:** `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php`, `config/services.php`, `config/routes.php`, and `composer.json:24-48` were reviewed for runtime dependency declarations, provider instantiation/tagging, optional services, route constraints, configuration invariants, disabled-provider behavior, package metadata, and registration. Existing dependency/container, configuration-schema, route/provider, metadata, and compatibility findings were not repeated.
- **Models, contracts, tests, documentation, and dead-code candidates:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php`, `README.md`, the available audit reports, and the complete Git diff were reviewed. No host-facing API could be safely classified as dead solely because it lacks an in-bundle caller, and no new regression, test-gap, documentation, resource, or performance issue was independently established.

## Current Git diff assessment

The working-tree diff was re-read in full. It includes bounded Facebook `signed_request` input, disabled outbound redirects, generic provider transport/token errors, stricter provider email-verification handling, bounded multi-tab OAuth state, checked passwordless challenge writes with rollback, the `ext-mbstring` declaration, and associated tests/documentation changes. These changes and their remaining limitations are already represented in the prior audit series and do not establish a distinct v36 finding.

## Verification boundaries

- No source, configuration, test, Composer, README, or existing audit report was modified by this audit; only this report is new.
- No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
- “No genuinely new findings” does not mean prior findings are fixed; it means this review found no additional finding eligible for reporting without repeating v1-v35 material.
