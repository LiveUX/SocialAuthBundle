# LiveUX SocialAuthBundle

Lightweight, zero-bloat OAuth 2.0 / OpenID Connect Symfony bundle supporting **Google**, **Facebook**, and **LinkedIn**.

## Features

- Uses `symfony/http-client` contracts (no third-party OAuth provider package lock-in)
- CSRF `state` validation with single-use session consumption
- PKCE (`S256`) for Google
- OIDC `nonce`, `iss`, and `aud` validation for Google and LinkedIn
- Meta Data Deletion `signed_request` HMAC-SHA256 verification for Facebook
- Host-application decoupling via `SocialUserHandlerInterface`
- Extensible: implement `OAuthProviderInterface` to register additional providers automatically

## Configuration

```yaml
liveux_social_auth:
    user_handler: App\Security\Sosyal\PromosyonSocialUserHandler
    rate_limiter: limiter.sosyal_giris
    providers:
        google:
            enabled: true
            client_id: '%env(OAUTH_GOOGLE_CLIENT_ID)%'
            client_secret: '%env(OAUTH_GOOGLE_CLIENT_SECRET)%'
        facebook:
            enabled: true
            client_id: '%env(OAUTH_FACEBOOK_CLIENT_ID)%'
            client_secret: '%env(OAUTH_FACEBOOK_CLIENT_SECRET)%'
        linkedin:
            enabled: true
            client_id: '%env(OAUTH_LINKEDIN_CLIENT_ID)%'
            client_secret: '%env(OAUTH_LINKEDIN_CLIENT_SECRET)%'
```
