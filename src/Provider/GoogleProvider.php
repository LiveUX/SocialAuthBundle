<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Provider;

use LiveUX\SocialAuthBundle\Enum\SocialProvider;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;

final class GoogleProvider extends AbstractOAuthProvider
{
    private const string AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const string USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function getName(): string
    {
        return SocialProvider::GOOGLE->value;
    }

    public function getLabel(): string
    {
        return SocialProvider::GOOGLE->label();
    }

    public function supportsPkce(): bool
    {
        return true;
    }

    public function supportsNonce(): bool
    {
        return true;
    }

    public function buildAuthorizationUrl(
        ProviderConfig $config,
        string $redirectUri,
        string $state,
        ?string $codeChallenge = null,
        ?string $nonce = null,
    ): string {
        $scopes = $this->resolveScopes($config, SocialProvider::GOOGLE->defaultScopes());

        return $this->buildUrl(self::AUTH_URL, [
            'client_id' => $config->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => $codeChallenge !== null ? 'S256' : null,
            'prompt' => 'select_account',
        ]);
    }

    public function fetchUserProfile(
        ProviderConfig $config,
        string $code,
        string $redirectUri,
        ?string $codeVerifier = null,
        ?string $expectedNonce = null,
    ): SocialUserProfile {
        $body = [
            'client_id' => $config->clientId,
            'client_secret' => $config->clientSecret,
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ];

        if ($codeVerifier !== null && $codeVerifier !== '') {
            $body['code_verifier'] = $codeVerifier;
        }

        $tokenData = $this->requestTokenPost(self::TOKEN_URL, $body);
        $idTokenClaims = is_string($tokenData['id_token'] ?? null)
            ? $this->decodeIdTokenClaims($tokenData['id_token'])
            : [];

        if ($idTokenClaims !== []) {
            $this->verifyOidcClaims($idTokenClaims, $config->clientId, $expectedNonce);
        }

        $accessToken = (string) $tokenData['access_token'];
        $userInfo = $this->requestJsonGet(self::USERINFO_URL, [
            'Authorization' => 'Bearer ' . $accessToken,
        ]);

        $providerUserId = $this->nullableString($userInfo['sub'] ?? $idTokenClaims['sub'] ?? null);
        if ($providerUserId === null) {
            throw new SocialAuthException('[google] Missing user identifier (sub).');
        }

        return new SocialUserProfile(
            provider: $this->getName(),
            providerUserId: $providerUserId,
            email: $this->normalizeEmail($userInfo['email'] ?? $idTokenClaims['email'] ?? null),
            emailVerified: (bool) ($userInfo['email_verified'] ?? $idTokenClaims['email_verified'] ?? false),
            firstName: $this->nullableString($userInfo['given_name'] ?? $idTokenClaims['given_name'] ?? null),
            lastName: $this->nullableString($userInfo['family_name'] ?? $idTokenClaims['family_name'] ?? null),
            displayName: $this->nullableString($userInfo['name'] ?? $idTokenClaims['name'] ?? null),
            avatarUrl: $this->nullableString($userInfo['picture'] ?? $idTokenClaims['picture'] ?? null),
            rawClaims: $userInfo,
        );
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function verifyOidcClaims(array $claims, string $expectedClientId, ?string $expectedNonce): void
    {
        $issuer = $claims['iss'] ?? null;
        if (!in_array($issuer, ['https://accounts.google.com', 'accounts.google.com'], true)) {
            throw new SocialAuthException('[google] Invalid OpenID Connect issuer.');
        }

        $aud = $claims['aud'] ?? null;
        if (!is_string($aud) || !hash_equals($expectedClientId, $aud)) {
            throw new SocialAuthException('[google] Invalid OpenID Connect audience.');
        }

        $this->verifyOidcNonce($expectedNonce, $claims);
    }
}
