# SocialAuthBundle Security and Quality Audit — v23

- **Audit date:** 2026-12-29
- **Scope:** Current `src/`, `config/`, `tests/`, `composer.json`, `README.md`, templates/docs, the current Git diff, and prior audit reports `docs/security-audit-v1.md` through `docs/security-audit-v22.md` where present.
- **Files present for comparison:** `docs/security-audit-v1.md` through `docs/security-audit-v22.md`.
- **Missing prior versions:** None; v20, v21, and v22 are now present in the workspace.
- **Restriction:** No bundle source, configuration, tests, Composer metadata, or existing audit report was changed. This report is the only file created by this audit.
- **Assessment type:** Read-only static/local audit; no live OAuth provider calls, production proxy or trusted-host review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already covered by v1–v19 were not repeated. Only a genuinely new, independently evidenced finding would be reported.

## Result

**No genuinely new, independently verifiable findings were identified in this audit.**

The current implementation and working-tree diff were independently re-read for security, exploits, bugs, error handling, performance, dead code, and edge cases. v20, v21, and v22 were also included after their reports became available. No additional issue could be separated from the prior findings without restating them.

## Areas rechecked without new findings

- `src/Service/SocialAuthManager.php:16-273`: provider/config resolution, duplicate-provider behavior, callback URL generation, multi-tab state storage and eviction, state consumption, expiry, callback errors, and callback parameter handling.
- `src/Controller/SocialAuthController.php:17-102` and `config/routes.php:8-21`: route/provider handling, rate-limit integration, callback delegation, and Facebook data-deletion request handling.
- `src/Provider/AbstractOAuthProvider.php:13-172` and all five providers (`GoogleProvider.php`, `FacebookProvider.php`, `LinkedInProvider.php`, `MicrosoftProvider.php`, and `AppleProvider.php`): token/profile requests, redirects, timeout and response handling, OIDC claims, nonce/audience behavior, PKCE, scopes, provider identity, email verification, and provider-specific edge cases.
- `src/Service/PasswordlessService.php:14-178`: normalization, cache-key construction, OTP attempts, cache write failures, token consumption, expiration, challenge replacement, rollback, and concurrent-cache behavior.
- `src/Model/*`, `src/Contract/*`, `src/DependencyInjection/Configuration.php`, `src/SocialAuthBundle.php`, and `config/services.php`: public API/serialization, dependency requirements, disabled-provider instantiation, service wiring, and configuration behavior.
- `tests/Unit/SocialAuthBundleTest.php`, `composer.json`, `README.md`, templates, and the complete current Git diff: regression coverage, metadata, documentation, performance implications, and apparent dead-code/API-surface concerns.

## Prior findings intentionally not repeated

The review again encountered only previously documented topics, including incomplete OIDC/JWT signature and claim validation; callback origin and trusted-proxy assumptions; account-linking and email-trust policy; provider-specific PKCE/nonce and scope behavior; Facebook token/query credential exposure and signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token consumption, challenge rotation, key canonicalization, and rollback ownership; dynamic configuration and duplicate providers; raw claims and serialization; response/body and timeout controls; route/provider policy; provider compatibility and error classification; dependency/container wiring; tests/CI; metadata/documentation; general performance; and apparent API/dead-code concerns. These remain prior-report material and are deliberately omitted as v23 findings.

## Verification boundaries

- No bundle source, configuration, tests, or Composer metadata was modified. This report was updated only to reflect the subsequently available v20–v22 reports.
- No new automated test, lint, CI, dependency-audit, or provider-integration result is claimed.
- The no-new-finding conclusion does not assert that prior findings are fixed; it means this fresh review found no additional reportable issue under the non-repetition rule.
