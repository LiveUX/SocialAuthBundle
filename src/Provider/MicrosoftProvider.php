<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Provider;

use LiveUX\SocialAuthBundle\Enum\SocialProvider;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;

final class MicrosoftProvider extends AbstractOAuthProvider
{
    private const string AUTH_URL = 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize';
    private const string TOKEN_URL = 'https://login.microsoftonline.com/common/oauth2/v2.0/token';
    private const string USERINFO_URL = 'https://graph.microsoft.com/oidc/userinfo';

    public function getName(): string
    {
        return SocialProvider::MICROSOFT->value;
    }

    public function getLabel(): string
    {
        return SocialProvider::MICROSOFT->label();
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
        $scopes = $this->resolveScopes($config, SocialProvider::MICROSOFT->defaultScopes());

        return $this->buildUrl(self::AUTH_URL, [
            'client_id' => $config->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'response_mode' => 'query',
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
            $aud = $idTokenClaims['aud'] ?? null;
            if (!is_string($aud) || !hash_equals($config->clientId, $aud)) {
                throw new SocialAuthException('[microsoft] Invalid OpenID Connect audience.');
            }
            $this->verifyOidcNonce($expectedNonce, $idTokenClaims);
        }

        $accessToken = (string) $tokenData['access_token'];
        $userInfo = $this->requestJsonGet(self::USERINFO_URL, [
            'Authorization' => 'Bearer ' . $accessToken,
        ]);

        $providerUserId = $this->nullableString($userInfo['sub'] ?? $idTokenClaims['sub'] ?? null);
        if ($providerUserId === null) {
            throw new SocialAuthException('[microsoft] Missing user identifier (sub).');
        }

        $email = $this->normalizeEmail($userInfo['email'] ?? $idTokenClaims['email'] ?? $idTokenClaims['preferred_username'] ?? null);
        $emailVerified = $email !== null && (bool) ($userInfo['email_verified'] ?? $idTokenClaims['email_verified'] ?? true);

        return new SocialUserProfile(
            provider: $this->getName(),
            providerUserId: $providerUserId,
            email: $email,
            emailVerified: $emailVerified,
            firstName: $this->nullableString($userInfo['givenname'] ?? $userInfo['given_name'] ?? $idTokenClaims['given_name'] ?? null),
            lastName: $this->nullableString($userInfo['familyname'] ?? $userInfo['family_name'] ?? $idTokenClaims['family_name'] ?? null),
            displayName: $this->nullableString($userInfo['name'] ?? $idTokenClaims['name'] ?? null),
            avatarUrl: null,
            rawClaims: $userInfo,
        );
    }
}
