<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Provider;

use LiveUX\SocialAuthBundle\Enum\SocialProvider;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;

final class FacebookProvider extends AbstractOAuthProvider
{
    private const string GRAPH_VERSION = 'v21.0';
    private const string AUTH_URL = 'https://www.facebook.com/' . self::GRAPH_VERSION . '/dialog/oauth';
    private const string TOKEN_URL = 'https://graph.facebook.com/' . self::GRAPH_VERSION . '/oauth/access_token';
    private const string USERINFO_URL = 'https://graph.facebook.com/' . self::GRAPH_VERSION . '/me';

    public function getName(): string
    {
        return SocialProvider::FACEBOOK->value;
    }

    public function getLabel(): string
    {
        return SocialProvider::FACEBOOK->label();
    }

    public function buildAuthorizationUrl(
        ProviderConfig $config,
        string $redirectUri,
        string $state,
        ?string $codeChallenge = null,
        ?string $nonce = null,
    ): string {
        $scopes = $this->resolveScopes($config, SocialProvider::FACEBOOK->defaultScopes());

        return $this->buildUrl(self::AUTH_URL, [
            'client_id' => $config->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(',', $scopes),
            'state' => $state,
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
            'client_id' => $config->clientId,
            'client_secret' => $config->clientSecret,
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);
        $accessToken = (string) $tokenData['access_token'];

        $profileUrl = $this->buildUrl(self::USERINFO_URL, [
            'fields' => 'id,name,first_name,last_name,email,picture.type(large)',
            'appsecret_proof' => hash_hmac('sha256', $accessToken, $config->clientSecret),
        ]);

        $userInfo = $this->requestJsonGet($profileUrl, [
            'Authorization' => 'Bearer ' . $accessToken,
        ]);
        $providerUserId = $this->requireValidSubject($userInfo['id'] ?? null, 'id');

        $email = $this->normalizeEmail($userInfo['email'] ?? null);
        $avatarUrl = null;
        if (isset($userInfo['picture']['data']['url'])) {
            $avatarUrl = SocialUserProfile::sanitizeHttpsUrl($userInfo['picture']['data']['url']);
        }

        return new SocialUserProfile(
            provider: $this->getName(),
            providerUserId: $providerUserId,
            email: $email,
            // Meta Graph API only returns the email field when it is verified on Facebook.
            emailVerified: $email !== null,
            firstName: $this->nullableString($userInfo['first_name'] ?? null, 128),
            lastName: $this->nullableString($userInfo['last_name'] ?? null, 128),
            displayName: $this->nullableString($userInfo['name'] ?? null, 255),
            avatarUrl: $avatarUrl,
            rawClaims: $userInfo,
        );
    }

    /**
     * Verifies and decodes a Meta Data Deletion Callback `signed_request`.
     *
     * @return array<string, mixed>
     */
    public function parseSignedRequest(string $signedRequest, #[\SensitiveParameter] string $appSecret): array
    {
        if ($appSecret === '') {
            throw new SocialAuthException('[facebook] Missing app secret for signed_request verification.');
        }

        if ($signedRequest === '' || strlen($signedRequest) > 65536) {
            throw new SocialAuthException('[facebook] Invalid signed_request size.');
        }

        $parts = explode('.', $signedRequest, 2);
        if (count($parts) !== 2) {
            throw new SocialAuthException('[facebook] Invalid signed_request format.');
        }

        [$encodedSig, $payload] = $parts;
        if ($encodedSig === '' || $payload === '') {
            throw new SocialAuthException('[facebook] Invalid signed_request format.');
        }

        $sig = self::base64UrlDecode($encodedSig);
        $rawData = self::base64UrlDecode($payload);

        if ($sig === null || strlen($sig) !== 32 || $rawData === null || $rawData === '') {
            throw new SocialAuthException('[facebook] Invalid signed_request encoding.');
        }

        $expectedSig = hash_hmac('sha256', $payload, $appSecret, true);
        if (!hash_equals($expectedSig, $sig)) {
            throw new SocialAuthException('[facebook] signed_request signature mismatch.');
        }

        try {
            $data = json_decode($rawData, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SocialAuthException('[facebook] Invalid signed_request JSON payload.', 0, $e);
        }

        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new SocialAuthException('[facebook] Invalid signed_request payload type.');
        }

        if (isset($data['algorithm'])) {
            if (!is_string($data['algorithm']) || strtoupper($data['algorithm']) !== 'HMAC-SHA256') {
                throw new SocialAuthException('[facebook] Unsupported signed_request algorithm.');
            }
        }

        if (isset($data['issued_at'])) {
            $issuedAt = $data['issued_at'];
            if (!self::isValidNumericTimestamp($issuedAt)) {
                throw new SocialAuthException('[facebook] Invalid signed_request issued_at claim.');
            }
            $now = time();
            if ($issuedAt > ($now + 300) || $issuedAt < ($now - 86400)) {
                throw new SocialAuthException('[facebook] Expired or future signed_request.');
            }
        }

        return $data;
    }

    private static function base64UrlDecode(string $input): ?string
    {
        $remainder = strlen($input) % 4;
        if ($remainder > 0) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($input, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
