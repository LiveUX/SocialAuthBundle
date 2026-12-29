# SocialAuthBundle Security and Quality Audit — v22

- **Audit date:** 2026-12-29
- **Scope:** Fresh read-only review of the current `src/`, `config/`, `tests/`, `composer.json`, README/templates/docs, current Git diff, and prior reports `docs/security-audit-v1.md` through `docs/security-audit-v21.md` where present.
- **Prior reports present:** v1–v19.
- **Prior reports missing:** `docs/security-audit-v20.md` and `docs/security-audit-v21.md` were not present in the workspace.
- **Restriction:** No source, configuration, test, Composer, or existing audit report was changed. This report is the only file created.
- **Assessment type:** Static local audit only; no live provider integration, production proxy/cache/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test.
- **Reporting rule:** Findings already covered by v1–v19 were excluded. Only genuinely new, independently evidenced findings are reportable here.

## Result

**No genuinely new, independently verifiable findings were identified in this audit.**

The current implementation and working-tree diff were re-read across OAuth authorization and callback/session handling, all five providers, outbound HTTP transport, Facebook data deletion, passwordless cache operations, models and contracts, dynamic configuration, dependency/container wiring, routes, tests, Composer metadata, README/templates, performance/resource behavior, apparent dead code, and edge cases. Every concern that could be substantiated was already covered by v1–v19; no additional security issue, exploit, bug, performance problem, error-handling defect, dead-code finding, or independent edge case could be separated without repeating an earlier item.

## Areas rechecked without new findings

- `src/Service/SocialAuthManager.php:16-274`: provider/config resolution, multi-tab state storage and bounded cleanup, state consumption, expiry/error ordering, callback URL generation, and PKCE/nonce hand-off.
- `src/Provider/AbstractOAuthProvider.php:13-172` and all providers: token/profile transport, disabled redirects, timeout and response handling, OIDC claim/nonce behavior, provider identity extraction, email verification, scopes, and provider-specific edge cases.
- `src/Controller/SocialAuthController.php:17-103`: rate-limit handling, callback delegation, and Facebook signed-request size/parsing/data-deletion behavior.
- `src/Service/PasswordlessService.php:14-179`: normalization, cache-key construction, OTP attempts, expiry, token consumption, save failures, challenge rotation, and rollback/concurrency behavior.
- `src/Model/*`, `src/Contract/*`, `src/DependencyInjection/Configuration.php`, `src/SocialAuthBundle.php`, and `config/services.php`: serialization, public API contracts, config invariants, optional dependencies, provider registration, disabled-provider behavior, and container wiring.
- `tests/Unit/SocialAuthBundleTest.php`, `composer.json`, `README.md`, templates, and the complete current Git diff: test coverage, package requirements, documentation consistency, performance implications, and apparent dead code/API surface.

## Prior findings deliberately not repeated

The review again encountered only previously reported topics, including incomplete OIDC/JWT validation; callback origin/trusted-proxy assumptions; account linking and email trust; provider PKCE/nonce and claim consistency; Facebook credential/token transport, signed-request replay/validation/error behavior; passwordless abuse, input bounds, rate limiting, cache atomicity, token rotation, key canonicalization, and rollback ownership; dynamic configuration and duplicate providers; raw claims and profile serialization; dependency/container wiring; response-size and timeout controls; route/provider policy; provider error classification and compatibility; tests/CI; metadata/documentation; and general performance/API-surface concerns. These remain prior-report material and are intentionally not restated as v22 findings.

## Verification boundaries

- No bundle source, configuration, test, Composer file, README/template, or prior audit report was modified.
- No new automated test, lint, CI, dependency-audit, or provider-integration result is claimed.
- “No genuinely new findings” does not mean prior findings are fixed; it means this fresh review found no additional issue eligible for reporting under the non-repetition rule.
