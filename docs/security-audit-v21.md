# SocialAuthBundle Security and Quality Audit - v21

- **Audit date:** 2026-12-29
- **Scope:** Fresh read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, templates, current Git diff, and existing audit reports.
- **Prior-report comparison:** `docs/security-audit-v1.md` through `docs/security-audit-v19.md` are present and were compared. `docs/security-audit-v20.md` is not present in the workspace.
- **Restriction:** No source, configuration, test, Composer, or existing report file was changed. This report is the only file created by this audit.
- **Reporting rule:** Findings already documented in v1-v19 were not repeated. Only genuinely new, independently evidenced findings are reportable here.
- **Assessment type:** Static local audit only; no live provider integration, production proxy/cache/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.

## Result

**No genuinely new, independently verifiable findings were identified in this audit.**

The current working-tree changes were re-read, including multi-tab OAuth state handling and bounded session state in `src/Service/SocialAuthManager.php:123-174`, strict provider email-verification checks in the provider implementations, bounded Facebook `signed_request` input in `src/Controller/SocialAuthController.php:64-70` and `src/Provider/FacebookProvider.php:104-108`, disabled outbound redirects and generic transport errors in `src/Provider/AbstractOAuthProvider.php:46-98`, and checked passwordless challenge writes in `src/Service/PasswordlessService.php:34-57`. These changes do not establish an additional issue distinct from the already reported findings.

## Areas rechecked without new findings

- **OAuth security and edge cases:** callback URL generation, state consumption/expiry, concurrent tabs, provider lookup, PKCE and nonce hand-off, callback error ordering, and provider-specific OIDC behavior in `src/Service/SocialAuthManager.php:84-239` and all provider classes. Previously reported OIDC/JWT, callback-origin, PKCE/nonce, claim-consistency, route/provider, and state-retry issues were not repeated.
- **Outbound HTTP and provider parsing:** token/profile requests, redirect policy, bearer-token handling, response decoding, timeout behavior, provider identifiers, email semantics, and Facebook signed-request parsing in `src/Provider/AbstractOAuthProvider.php:34-170` and `src/Provider/*`. Previously reported token transport, response-size, timeout, error-classification, Graph-version, and signed-request findings were not repeated.
- **Passwordless lifecycle:** normalization, cache-key construction, OTP attempt handling, token consumption, expiry, save failure, rollback, and concurrent challenge behavior in `src/Service/PasswordlessService.php:26-177`. Existing input, rate-limit, atomicity, cache-key, token lifecycle, and rollback findings were not repeated.
- **Configuration and wiring:** provider configuration, dynamic configuration, tagged provider registration, optional dependencies, cache wiring, routes, and package requirements in `src/DependencyInjection/Configuration.php`, `src/SocialAuthBundle.php`, `config/services.php`, `config/routes.php`, and `composer.json`. Existing dependency/container, metadata, config-schema, duplicate-provider, and disabled-provider findings were not repeated.
- **Models, API surface, tests, and documentation:** `src/Model/*`, `src/Contract/*`, `tests/Unit/SocialAuthBundleTest.php`, `README.md`, templates, and the complete current diff were reviewed for new bugs, dead code, performance problems, and edge cases. No additional issue could be independently established without duplicating prior reports or treating a public host-application API as dead code solely because it lacks an in-bundle caller.

## Prior findings deliberately not repeated

The reports already cover the previously identified OIDC/JWT validation and trust-boundary concerns, callback origin and route assumptions, account-linking/email policy, provider PKCE/nonce and claim behavior, token/credential exposure, response limits and transport settings, Facebook signed-request and data-deletion handling, passwordless abuse/input/cache/atomicity/rollback behavior, dynamic configuration and provider registration, profile/raw-claim serialization, dependency/container wiring, package metadata, test/CI gaps, documentation, performance/telemetry, and apparent API/dead-code concerns.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README, template, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, provider-integration, or production-observability result is claimed.
- The no-new-finding conclusion does not mean prior findings are fixed; it means this fresh review found no additional finding eligible for reporting under the non-repetition rule.
