# SocialAuthBundle Security and Quality Audit — v19

- **Audit date:** 2026-12-29
- **Scope:** Fresh read-only review of the current `src/`, `config/`, `tests/`, `composer.json`, `README.md`, existing documentation, and current Git diff; compared with `docs/security-audit-v1.md` through `docs/security-audit-v18.md` where present.
- **Files present for comparison:** `docs/security-audit-v1.md` through `docs/security-audit-v16.md`. No v17 or v18 report was present in the workspace.
- **Restriction:** No source, configuration, test, or Composer file was changed. This report is the only file created by this audit.
- **Assessment type:** Static local audit only; no live provider integration, production proxy/log review, distributed-cache race test, load test, dependency vulnerability audit, or penetration test.
- **Reporting rule:** Findings already covered by v1–v16 are not repeated. Only genuinely new, independently evidenced findings are reportable here.

## Result

**No genuinely new findings were identified in this audit.**

The current implementation and working-tree diff were re-read across OAuth/OIDC authorization and callback handling, session state storage, all five providers, outbound HTTP transport, Facebook data deletion, passwordless cache operations, dynamic configuration, service/container wiring, routes, models/contracts, tests, Composer metadata, README/documentation, and apparent dead code. No additional security issue, exploit, bug, performance problem, error-handling defect, dead-code finding, or edge case could be separated reliably from a finding already documented in v1–v16.

## Areas rechecked without new findings

- `src/Service/SocialAuthManager.php:16-273`: provider lookup/configuration, bounded multi-tab state storage, state consumption, callback error ordering, expiry checks, callback URL generation, and PKCE/nonce hand-off.
- `src/Provider/AbstractOAuthProvider.php:13-172` and all providers (`GoogleProvider.php`, `FacebookProvider.php`, `LinkedInProvider.php`, `MicrosoftProvider.php`, `AppleProvider.php`): token/profile transport, redirect disabling, response handling, OIDC claim/nonce behavior, provider identity extraction, email verification, scopes, and provider-specific edge cases.
- `src/Controller/SocialAuthController.php:17-102` and `config/routes.php:8-21`: route constraints, rate-limit integration, callback error delegation, and Facebook signed-request handling.
- `src/Service/PasswordlessService.php:14-178`: normalization, cache-key construction, OTP attempt lifecycle, token consumption, save failures, rollback, expiration, and concurrent challenge behavior.
- `src/Model/*`, `src/Contract/*`, `src/DependencyInjection/Configuration.php`, `src/SocialAuthBundle.php`, and `config/services.php`: serialization, public API contracts, dynamic configuration, optional dependencies, provider registration, disabled-provider behavior, and container wiring.
- `tests/Unit/SocialAuthBundleTest.php`, `composer.json`, `README.md`, and the complete current Git diff: test coverage, package requirements, documentation consistency, and changes currently staged in the working tree.

## Prior findings deliberately not repeated

The review again encountered issues already recorded in earlier reports, including incomplete OIDC/JWT validation; callback origin and trusted proxy assumptions; account-linking and email-trust policy; provider-specific PKCE/nonce behavior; Facebook token/query credential exposure and signed-request validation/replay/error behavior; passwordless abuse, rate limits, input normalization, cache atomicity, token rotation, cache-key canonicalization, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile deserialization; response-schema/body and timeout controls; route/provider policy; provider compatibility and error classification; dependency/container wiring; tests/CI; metadata/documentation/performance; and apparent API/dead-code concerns. These were intentionally not restated as v19 findings.

## Verification boundaries

- No bundle source, configuration, tests, Composer metadata, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, or provider-integration result is claimed.
- “No genuinely new findings” does not mean prior findings are fixed; it means this fresh review found no additional issue that could be reported without duplicating v1–v16.
