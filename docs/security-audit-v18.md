# SocialAuthBundle Security and Quality Audit — v18

- **Audit date:** 2026-12-29
- **Scope:** Current `src/`, `config/`, `tests/`, `composer.json`, README/docs, current Git diff, and `docs/security-audit-v1.md` through `docs/security-audit-v17.md` (the workspace contains v1–v14; v15–v17 were not present).
- **Restriction:** This was a fresh read-only audit. No source, configuration, test, Composer, or existing audit file was modified; this report is the only file created.
- **Reporting rule:** Findings already reported in v1–v17 were not repeated. Only a genuinely new, independently evidenced issue would be listed.
- **Assessment limits:** Static/local review only; no live provider calls, production proxy/trusted-host review, distributed-cache race test, load test, or penetration test.

## Result

**No genuinely new, independently verifiable findings were identified in this audit.**

The current implementation, all five providers, dependency/configuration wiring, routes, passwordless service, tests, documentation, and the working-tree diff were re-read. The current diff was also compared with the prior audit conclusions. It contains changes and tests that were already covered by earlier reports, including bounded Facebook signed-request input, generic provider errors and redirect disabling, strict provider email checks, multi-tab OAuth state storage, passwordless save-result handling, and the rollback race documented in v13. None produced a distinct new finding for v18.

## Areas specifically rechecked without new findings

- OAuth state, callback parameter handling, session consumption, callback URL generation, rate limiting, and provider routing.
- PKCE, nonce and OIDC/JWT claim handling across Google, LinkedIn, Microsoft and Apple.
- Facebook token/profile requests, signed-request parsing, data-deletion handling and provider-specific errors.
- Passwordless OTP/magic-link expiry, attempt limits, cache key construction, challenge rotation, rollback and concurrent cache behavior.
- Dynamic provider configuration, duplicate provider registration, scope handling and profile serialization/raw claims.
- HTTP timeouts, redirects, response decoding/size behavior, Composer metadata, Symfony service wiring, tests, dead-code/API surface, performance and documentation.

These areas still contain concerns described by v1–v14 in some cases, but they are not new under the requested non-repetition rule. In particular, v13's specific rollback ownership race remains the applicable report for the `createChallenge()` rollback path; it is not reissued as a v18 finding.

## Verification boundaries

- No bundle source, config, test, Composer file, README, or prior audit report was changed.
- No new test or CI result is claimed.
- The absence of a v18 finding does not mean prior findings are fixed; it means this fresh review found no additional issue that could be reported without repeating them.
