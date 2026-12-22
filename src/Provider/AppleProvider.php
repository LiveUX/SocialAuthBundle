<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Provider;

use LiveUX\SocialAuthBundle\Enum\SocialProvider;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;

final class AppleProvider extends AbstractOAuthProvider
{
    private const string AUTH_URL = 'https://appleid.apple.com/auth/authorize';
    private const string TOKEN_URL = 'https://appleid.apple.com/auth/token';

    public function getName(): string
    {
        return SocialProvider::APPLE->value;
    }

    public function getLabel(): string
    {
        return SocialProvider::APPLE->label();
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
        $scopes = $this->resolveScopes($config, SocialProvider::APPLE->defaultScopes());

        return $this->buildUrl(self::AUTH_URL, [
            'client_id' => $config->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'response_mode' => 'query',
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
        // Apple expects client_secret to be a signed ES256 JWT generated from the Apple Developer Team ID, Key ID, and .p8 private key.
        $tokenData = $this->requestTokenPost(self::TOKEN_URL, [
            'client_id' => $config->clientId,
            'client_secret' => $config->clientSecret,
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ]);

        $idToken = $this->nullableString($tokenData['id_token'] ?? null);
        if ($idToken === null) {
            throw new SocialAuthException('[apple] Missing id_token in response.');
        }

        $claims = $this->decodeIdTokenClaims($idToken);
        if ($claims === []) {
            throw new SocialAuthException('[apple] Invalid id_token payload.');
        }

        $issuer = $claims['iss'] ?? null;
        if ($issuer !== 'https://appleid.apple.com') {
            throw new SocialAuthException('[apple] Invalid OpenID Connect issuer.');
        }

        $aud = $claims['aud'] ?? null;
        if (!is_string($aud) || !hash_equals($config->clientId, $aud)) {
            throw new SocialAuthException('[apple] Invalid OpenID Connect audience.');
        }

        $this->verifyOidcNonce($expectedNonce, $claims);

        $providerUserId = $this->nullableString($claims['sub'] ?? null);
        if ($providerUserId === null) {
            throw new SocialAuthException('[apple] Missing user identifier (sub).');
        }

        $email = $this->normalizeEmail($claims['email'] ?? null);
        $rawVerified = $claims['email_verified'] ?? false;
        $emailVerified = $email !== null && ($rawVerified === true || $rawVerified === 'true');

        return new SocialUserProfile(
            provider: $this->getName(),
            providerUserId: $providerUserId,
            email: $email,
            emailVerified: $emailVerified,
            firstName: null,
            lastName: null,
            displayName: null,
            avatarUrl: null,
            rawClaims: $claims,
        );
    }
}
