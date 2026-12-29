# LiveUX SocialAuthBundle

Lightweight, zero-bloat OAuth 2.0 / OpenID Connect Symfony bundle supporting **Google**, **Facebook**, **LinkedIn**, **Microsoft**, and **Apple**.

## Features

- Uses `symfony/http-client` contracts with streaming 1 MiB response-size cap and explicit TLS peer/host verification
- Multi-tab CSRF `state` validation with single-use session consumption and `no-store` / `no-referrer` redirect headers
- PKCE (`S256`) for Google and Microsoft with fail-closed session-downgrade protection
- OIDC `iss`, `aud` (string or array + `azp`), `exp`, `nbf`, `iat`, `nonce`, and `sub` cross-endpoint verification
- Apple `response_mode=form_post` support with CSP-safe `SameSite=Lax` ephemeral relay bounce and first-login `user` name extraction
- Meta Data Deletion `signed_request` HMAC-SHA256 verification and `appsecret_proof` for Facebook
- Database / admin-panel credential support via `ProviderConfigProviderInterface` (with `kernel.reset` worker cache clearing)
- Passwordless 6-digit OTP and single-use magic-link service (`PasswordlessService`) with generation-based revocation
- Host-application decoupling via `SocialUserHandlerInterface`
- Security audit history in [`docs/deep-audit-2026-12-29.md`](docs/deep-audit-2026-12-29.md)

## Configuration (Database / Admin Panel Provider — Recommended)

```yaml
liveux_social_auth:
    user_handler: App\Security\Sosyal\PromosyonSocialUserHandler
    config_provider: App\Service\Sistem\Ayarlar\SiteSosyalGirisConfigProvider
    rate_limiter: limiter.sosyal_giris
    http_timeout: 10.0
    passwordless:
        cache_pool: cache.app
        ttl_seconds: 300
        max_attempts: 5
```
