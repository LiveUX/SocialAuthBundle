<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Provider;

use LiveUX\SocialAuthBundle\Enum\SocialProvider;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;

final class LinkedInProvider extends AbstractOAuthProvider
{
    private const string AUTH_URL = 'https://www.linkedin.com/oauth/v2/authorization';
    private const string TOKEN_URL = 'https://www.linkedin.com/oauth/v2/accessToken';
    private const string USERINFO_URL = 'https://api.linkedin.com/v2/userinfo';

    public function getName(): string
    {
        return SocialProvider::LINKEDIN->value;
    }

    public function getLabel(): string
    {
        return SocialProvider::LINKEDIN->label();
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
        $scopes = $this->resolveScopes($config, SocialProvider::LINKEDIN->defaultScopes());

        return $this->buildUrl(self::AUTH_URL, [
            'response_type' => 'code',
            'client_id' => $config->clientId,
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', $scopes),
            'state' => $state,
            'nonce' => $nonce,
        ]);
    }

    public function fetchUserProfile(
        ProviderConfig $config,
        string $code,
        string $redirectUri,
        ?string $codeVerifier = null,
        ?string $expectedNonce = null,
    ): SocialUserProfile {
        $tokenData = $this->requestTokenPost(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $config->clientId,
            'client_secret' => $config->clientSecret,
            'redirect_uri' => $redirectUri,
        ]);

        $idTokenClaims = is_string($tokenData['id_token'] ?? null)
            ? $this->decodeIdTokenClaims($tokenData['id_token'])
            : [];

        if ($idTokenClaims !== []) {
            $this->verifyOidcNonce($expectedNonce, $idTokenClaims);
        }

        $accessToken = (string) $tokenData['access_token'];
        $userInfo = $this->requestJsonGet(self::USERINFO_URL, [
            'Authorization' => 'Bearer ' . $accessToken,
        ]);

        $providerUserId = $this->nullableString($userInfo['sub'] ?? $idTokenClaims['sub'] ?? null);
        if ($providerUserId === null) {
            throw new SocialAuthException('[linkedin] Missing user identifier (sub).');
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
}
