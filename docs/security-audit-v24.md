# SocialAuthBundle Security and Quality Audit - v24

- **Audit date:** 2026-12-29
- **Scope:** Current `src/`, `config/`, `tests/`, `composer.json`, README/templates, current Git diff, and prior reports `docs/security-audit-v1.md` through `docs/security-audit-v23.md`.
- **Prior reports present:** All versions v1-v23 are present and were compared.
- **Restriction:** No source, configuration, test, Composer, README, or existing audit report was changed. This report is the only file created by this audit.
- **Assessment type:** Read-only static/local review. No live provider calls, production proxy/log review, distributed-cache race reproduction, load test, dependency audit, or penetration test was performed.
- **Reporting rule:** Findings already documented in v1-v23 are intentionally not repeated. Only a genuinely new, independently evidenced finding is reportable.

## Result

**No genuinely new, independently evidenced findings were identified in this audit.**

The complete current working-tree diff and the bundle's source, configuration, tests, Composer metadata, routes, templates, and documentation were re-read. No additional security vulnerability, exploit, bug, error-handling defect, performance issue, dead-code finding, or edge case could be separated reliably from findings already recorded in v1-v23.

## Evidence and areas rechecked without new findings

- `src/Service/SocialAuthManager.php:16-274`: provider registration and configuration resolution, bounded multi-tab session state, state consumption and expiry, callback error ordering, callback URL generation, and PKCE/nonce hand-off. The existing state, callback-origin, dynamic-configuration, duplicate-provider, and retry findings are prior-report material.
- `src/Provider/AbstractOAuthProvider.php:13-172` and all provider classes: token/profile transport, redirect policy, timeout/deadline handling, response decoding, bearer-token handling, OIDC claims and nonce behavior, provider identity, email verification, scopes, and provider-specific edge cases. Existing JWT/OIDC, response-size/schema, token transport, PKCE/nonce, compatibility, and error-classification findings are not new.
- `src/Controller/SocialAuthController.php:17-102` and `config/routes.php:8-21`: route constraints, optional rate limiting, callback delegation, Facebook signed-request size/parsing, and data-deletion handling. Existing route policy, signed-request validation/replay, and error-exposure findings are not repeated.
- `src/Service/PasswordlessService.php:14-179`: normalization, cache keys, OTP attempts, expiry, single-use token consumption, save failures, challenge replacement, rollback, and concurrency behavior. Existing passwordless input, abuse/rate-limit, atomicity, token lifecycle, cache-key, and rollback findings cover the observed concerns.
- `src/Model/*`, `src/Contract/*`, `src/DependencyInjection/Configuration.php:25-125`, `src/SocialAuthBundle.php:27-111`, and `config/services.php:21-82`: public API/serialization, configuration invariants, optional dependencies, provider instantiation and tagging, cache wiring, and controller wiring. Existing profile/raw-claim, dependency/container, metadata, and API/dead-code findings are prior findings.
- `tests/Unit/SocialAuthBundleTest.php:26-314`, `composer.json`, README/templates, and the complete Git diff: regression coverage, package requirements, documentation consistency, resource behavior, and the current hardening changes. The diff's bounded signed-request input, disabled redirects, generic provider errors, strict email checks, multi-tab state storage, and checked passwordless writes do not establish a distinct v24 issue.

## Severity, impact, and recommendation

Because no new finding was substantiated, there is no v24 severity, impact, or remediation recommendation to assign. Prior findings remain applicable and are not implied to be fixed by this no-new-findings result.

## Verification boundary

No source, configuration, test, Composer metadata, README/template, or prior audit report was modified. No new automated test, lint, CI, dependency-audit, provider-integration, load-test, or penetration-test result is claimed.
