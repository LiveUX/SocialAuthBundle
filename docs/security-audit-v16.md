# SocialAuthBundle Security and Quality Audit — v16

- **Audit date:** 2026-12-29
- **Scope:** Fresh read-only review of current `src/`, `config/`, `tests/`, `composer.json`, `README.md`, templates, current Git diff, and `docs/security-audit-v1.md` through `docs/security-audit-v15.md` (the workspace contains v1–v14; no v15 file was present).
- **Restriction:** No source, configuration, test, Composer, or existing audit file was changed. This report is the only file created for this audit.
- **Reporting rule:** Findings already documented in v1–v14 were not repeated. Only a genuinely new, independently evidenced issue would be listed.
- **Assessment type:** Static local audit; no live provider integration, production proxy/cache analysis, load test, distributed-cache race test, or penetration test.

## Result

**No genuinely new findings were identified in this audit.**

The current implementation and working-tree diff were re-read across OAuth/OIDC state handling, all five providers, outbound HTTP behavior, Facebook data deletion, passwordless cache operations, dynamic configuration, dependency/container wiring, routes, models, tests, Composer metadata, README, and templates. The remaining issues and hardening opportunities observed are already covered by v1–v14 and therefore are intentionally not repeated here.

## Areas rechecked without new findings

- OIDC/JWT signature and claim validation, nonce/issuer/audience behavior, and provider identity consistency.
- Callback origin, trusted proxy/Host assumptions, route/provider handling, state consumption, callback retry semantics, and response parameters.
- Account linking and verified-email policy, profile deserialization/identity validation, raw claims, and serialization behavior.
- Provider PKCE/scope support, token/query credential exposure, response schema/body limits, redirect policy, timeout model, TLS/transport behavior, Graph API versioning, and error classification.
- Facebook `signed_request` replay, parsing/format/user-id validation, public parser errors, and data-deletion handling.
- Passwordless input normalization and cache-key canonicalization, rate limits, OTP attempt persistence, token replay/rotation, cache atomicity, rollback ownership, and API integration boundaries.
- Dynamic provider configuration, duplicate provider names, optional/runtime dependencies, disabled-provider instantiation, and service/container wiring.
- Test coverage, CI/static analysis, package metadata, documentation, performance/telemetry, and apparent dead-code/API-surface concerns.

## Working-tree diff assessment

The current diff contains previously reviewed changes, including bounded Facebook `signed_request` input, disabled outbound redirects, generic provider exception messages, strict provider email-verification checks, passwordless cache-save result handling, and multi-tab OAuth state storage. None yielded a distinct finding beyond the findings already recorded in the prior audit series.

No new severity, impact, exploit path, error, performance issue, edge case, or safely removable dead code could be substantiated without restating an earlier report item.

## Verification boundaries

- No bundle source, config, tests, Composer metadata, or prior audit report was modified.
- No new automated test or CI result is claimed by this report.
- “No new findings” does not mean prior findings are fixed; it means they are not new for v16.
