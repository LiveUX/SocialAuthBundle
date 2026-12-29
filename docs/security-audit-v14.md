# SocialAuthBundle Security and Quality Audit — v14

- **Audit date:** 2026-12-29
- **Scope:** Current `src/`, `config/`, `tests/`, `composer.json`, README/docs, current Git diff, and `docs/security-audit-v1.md` through `docs/security-audit-v13.md`.
- **Restriction:** Per request, no source, configuration, test, or Composer files were changed. This report is the only file created.
- **Reporting rule:** Findings already reported in v1–v11 were not repeated. Only a genuinely new, independently evidenced issue would be listed.
- **Assessment type:** Fresh read-only static audit; no live provider, production proxy/cache, load, or penetration testing.

## Result

**No genuinely new, independently verifiable findings were identified in this audit.**

The current implementation and working-tree diff were re-read across authentication/session handling, all five providers, Facebook data deletion, passwordless cache behavior, service wiring, configuration, routes, Composer metadata, tests, and documentation. The current diff contains hardening and behavior changes (including redirect disabling, generic provider errors, strict email-verification checks, bounded Facebook signed-request input, passwordless save-result handling, and multi-tab OAuth state storage), but the remaining concerns observed are already covered by prior audit reports and therefore are intentionally not restated as v14 findings. v12 and v13 are present in the workspace and were included in the comparison.

## Prior findings deliberately not repeated

The following areas were rechecked but are not new: OIDC/JWT signature and claim validation; callback origin/trusted proxy assumptions; account-linking and email-trust policy; provider-specific PKCE and nonce behavior; Facebook token/query-secret exposure and signed-request replay/validation; passwordless abuse/rate limits, input limits, cache atomicity, challenge rotation, and cache-key canonicalization; dynamic configuration and duplicate providers; raw claims and profile deserialization; runtime dependency/container wiring; response-size and timeout controls; route/provider allowlisting; error classification; API/version compatibility; tests/CI; and metadata/documentation/performance concerns. These are documented in v1–v13, including v9’s cache-key collision finding, v11/v12 no-new-finding conclusions, and v13’s rollback ownership race.

## Verification boundaries

- No bundle source, config, test, Composer, or existing audit report was modified.
- No new test or CI result is claimed by this report.
- This conclusion does not mean prior findings have been fixed; it means they are not new for this audit version.
