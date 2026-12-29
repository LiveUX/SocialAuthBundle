# SocialAuthBundle Security and Quality Audit — v20

- **Audit date:** 2026-12-29
- **Scope:** Fresh read-only review of `src/`, `config/`, `tests/`, `composer.json`, `README.md`, templates, existing audit reports, and the complete current Git diff.
- **Prior reports compared:** `docs/security-audit-v1.md` through `docs/security-audit-v19.md`.
- **Missing prior versions:** None. All reports v1–v19 are present in the workspace.
- **Restriction:** No bundle source, configuration, test, Composer file, README, or existing report was modified. This report is the only file created by this audit.
- **Assessment limits:** Static local review only; no live provider integration, production proxy/log review, distributed-cache race test, load test, penetration test, or dependency vulnerability scan.
- **Reporting rule:** Findings already documented in v1–v19 are intentionally not repeated. Only a genuinely new, independently evidenced finding is reportable here.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

No additional security vulnerability, exploit, bug, error-handling defect, performance issue, dead-code finding, or edge case could be separated reliably from the prior reports. This conclusion includes the current working-tree changes; they do not establish a new finding beyond the existing audit record.

## Evidence and areas rechecked

- `src/Service/SocialAuthManager.php:16-273`: provider/config lookup, dynamic configuration, duplicate-provider behavior, OAuth state generation and bounded multi-tab session storage, state consumption, callback expiry/error ordering, callback URL generation, PKCE and nonce hand-off.
- `src/Provider/AbstractOAuthProvider.php:13-172`: URL construction, token/profile transport, timeout and redirect options, response decoding/schema handling, OIDC claim decoding, nonce behavior, string and email normalization.
- `src/Provider/GoogleProvider.php:12-128`, `LinkedInProvider.php:12-97`, `MicrosoftProvider.php:12-119`, `AppleProvider.php:12-110`, and `FacebookProvider.php:12-152`: provider-specific authorization, token exchange, identity extraction, OIDC claims, email verification, scopes, Facebook access-token/signed-request handling, and provider edge cases.
- `src/Controller/SocialAuthController.php:17-102` and `config/routes.php:8-21`: route constraints, callback/start rate-limit integration, callback error delegation, and Facebook data-deletion request handling.
- `src/Service/PasswordlessService.php:14-178`: input normalization, cache keys, OTP attempt lifecycle, expiry, single-use token consumption, save failures, challenge rotation, rollback, and concurrent-cache behavior.
- `src/Model/*`, `src/Contract/*`, `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php:27-111`, and `config/services.php:21-82`: DTO serialization, public contracts, configuration bounds, optional dependencies, provider registration, service wiring, and disabled-provider behavior.
- `tests/Unit/SocialAuthBundleTest.php:26-314`: current test additions and coverage boundaries; no test result beyond static inspection is claimed.
- `composer.json:1-54`, `README.md`, templates, and `git diff`: dependency metadata, provider/documentation consistency, apparent dead code, and all uncommitted changes.

## Prior findings deliberately not repeated

The review again encountered topics already reported in v1–v19, including incomplete OIDC/JWT signature and time validation; callback-origin and trusted-proxy assumptions; account-linking and email-trust policy; provider-specific PKCE/nonce behavior; Facebook credential/token URL exposure and signed-request replay/validation; passwordless abuse, rate limiting, input bounds, cache atomicity, token rotation, cache-key canonicalization, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile deserialization; response schema/body and timeout controls; route/provider allowlisting; provider compatibility and error classification; dependency/container wiring; tests/CI; metadata/documentation/performance; and API/dead-code concerns.

The current diff’s bounded Facebook `signed_request` input, disabled outbound redirects, generic provider errors, strict provider email checks, multi-tab OAuth state storage, and checked passwordless cache writes were also re-read. These changes and their remaining limitations are already covered by earlier reports and do not create a distinct v20 finding.

## Severity / impact / recommendation

Because no new finding was substantiated, there is no v20 severity, impact, or remediation recommendation to assign. Existing v1–v19 findings remain applicable and are not implied to be fixed by this no-new-findings result.

## Verification boundary

No source, configuration, test, Composer, README, or prior audit file was changed. No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
