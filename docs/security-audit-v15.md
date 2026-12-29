# SocialAuthBundle Security and Quality Audit — v15

- **Audit date:** 2026-12-29
- **Scope:** Fresh read-only review of current `src/`, `config/`, `tests/`, `composer.json`, README/docs, current Git diff, and `docs/security-audit-v1.md` through `docs/security-audit-v14.md`.
- **Restriction:** No source, configuration, test, or Composer files were changed. This report is the only file created.
- **Reporting rule:** Findings already reported in v1–v14 are intentionally excluded. This report lists only genuinely new, independently evidenced findings.
- **Assessment type:** Static local audit only; no live provider calls, production proxy/cache/log review, distributed race testing, load testing, or penetration test.

## Result

**No genuinely new, independently verifiable findings were identified in this audit.**

The current implementation and working-tree diff were re-read for security, performance, bugs, exploits, error handling, dead code, and edge cases. No additional issue could be separated reliably from a finding already documented in v1–v14.

## Files and areas reviewed

- OAuth/session/controller flow: `src/Controller/SocialAuthController.php:17-102` and `src/Service/SocialAuthManager.php:16-273`.
- Shared transport and all providers: `src/Provider/AbstractOAuthProvider.php:13-172`, `GoogleProvider.php:12-128`, `FacebookProvider.php:12-152`, `LinkedInProvider.php:12-97`, `MicrosoftProvider.php:12-119`, and `AppleProvider.php:12-110`.
- Passwordless cache and challenge lifecycle: `src/Service/PasswordlessService.php:14-178`.
- Models/contracts/enums/exceptions, dependency configuration, service wiring, and routes.
- `tests/Unit/SocialAuthBundleTest.php`, `composer.json`, `README.md`, and the complete current Git diff.
- Prior audit reports `docs/security-audit-v1.md`–`docs/security-audit-v14.md` were compared to prevent repetition.

## Category conclusion

- **Security/exploits:** No new exploit or trust-boundary failure was independently established. OIDC/JWT validation, callback origin, account-linking/email trust, provider-specific nonce/PKCE behavior, Facebook signed requests and token transport, route/provider policy, raw claims, and passwordless abuse/cache behavior are already covered by earlier reports.
- **Bugs/errors:** No new bug distinct from prior provider error classification, response-schema, callback-state, configuration, or passwordless cache findings was confirmed. The current diff's generic provider errors, bounded signed-request input, strict email checks, multi-tab state handling, and checked passwordless writes were re-read but do not create a separately reportable v15 issue beyond previously documented concerns.
- **Performance/availability:** No new independently evidenced resource or latency issue was found. Existing response-size, timeout, dynamic-config, rate-limit, cache-race, and dependency/container concerns are prior findings.
- **Dead code/API quality:** No production code could be safely classified as dead solely because it lacks internal callers; public services and DTO conversion methods may be host-application API. Existing metadata, documentation, test/CI, and API-contract concerns are prior findings.
- **Edge cases:** Malformed claims, missing callback parameters, unknown providers, multiple OAuth tabs, cache failures, malformed signed requests, and expired/consumed credentials were checked against the current code and prior reports; no genuinely new case was found.

## Prior findings deliberately not repeated

The audit specifically avoided restating the established issues in v1–v14, including OIDC/JWT signature and claim validation; callback origin/trusted proxy assumptions; account linking and email-verification policy; provider PKCE/nonce behavior; Facebook token/query-secret exposure, signed-request replay/validation, and error oracle behavior; passwordless input, rate limiting, atomicity, cache-key canonicalization, token rotation, and rollback ownership race; dynamic configuration and duplicate providers; raw claim and profile deserialization behavior; dependency/container wiring; response-size and timeout controls; route/provider allowlisting; error classification; API/version compatibility; tests/CI; and metadata/documentation/performance concerns.

## Verification boundaries

- No bundle source, config, test, or Composer file was modified.
- No new test, lint, dependency audit, or CI result is claimed by this report.
- “No new findings” does not mean prior findings are fixed; it means this fresh review found no additional issue that could be reported without duplicating v1–v14.
