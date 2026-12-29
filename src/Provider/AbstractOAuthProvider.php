<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Provider;

use LiveUX\SocialAuthBundle\Contract\OAuthProviderInterface;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

abstract class AbstractOAuthProvider implements OAuthProviderInterface
{
    private const int MAX_RESPONSE_BYTES = 1048576;
    private const int MAX_ID_TOKEN_BYTES = 32768;
    private const int OIDC_CLOCK_LEEWAY_SECONDS = 60;
    private const array ALLOWED_OIDC_ALGORITHMS = [
        'RS256', 'RS384', 'RS512',
        'PS256', 'PS384', 'PS512',
        'ES256', 'ES384', 'ES512',
    ];

    public function __construct(
        protected readonly HttpClientInterface $httpClient,
        protected readonly float $timeout = 10.0,
    ) {
        if (!is_finite($this->timeout) || $this->timeout <= 0.0) {
            throw new \InvalidArgumentException('HTTP timeout must be a positive finite number.');
        }
    }

    public function supportsPkce(): bool
    {
        return false;
    }

    public function supportsNonce(): bool
    {
        return false;
    }

    /**
     * @param array<string, string|null> $params
     */
    protected function buildUrl(string $baseUrl, array $params): string
    {
        $filtered = array_filter($params, static fn (?string $value): bool => $value !== null && $value !== '');

        return $baseUrl . '?' . http_build_query($filtered, '', '&', \PHP_QUERY_RFC3986);
    }

    /**
     * @param array<string, string> $body
     *
     * @return array<string, mixed>
     */
    protected function requestTokenPost(string $url, #[\SensitiveParameter] array $body): array
    {
        try {
            $response = $this->httpClient->request('POST', $url, [
                'body' => $body,
                'headers' => ['Accept' => 'application/json'],
                'timeout' => $this->timeout,
                'max_duration' => $this->timeout + 5.0,
                'max_redirects' => 0,
                'verify_peer' => true,
                'verify_host' => true,
            ]);

            $status = $response->getStatusCode();
            $data = $this->decodeBoundedJsonResponse($response, sprintf('[%s] Token request failed.', $this->getName()));
        } catch (ExceptionInterface) {
            // Client exceptions can contain request URLs with OAuth codes or credentials.
            throw new SocialAuthException(sprintf('[%s] Token request failed.', $this->getName()));
        }

        $accessToken = $data['access_token'] ?? null;
        if ($status < 200 || $status >= 300 || !is_string($accessToken) || $accessToken === '' || strlen($accessToken) > 16384 || preg_match('/[\x00-\x1F\x7F]/', $accessToken) === 1) {
            // Provider-controlled error text should not be exposed by host application error handlers.
            throw new SocialAuthException(sprintf('[%s] Token exchange failed.', $this->getName()));
        }

        return $data;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, mixed>
     */
    protected function requestJsonGet(string $url, #[\SensitiveParameter] array $headers = []): array
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'headers' => array_merge(['Accept' => 'application/json'], $headers),
                'timeout' => $this->timeout,
                'max_duration' => $this->timeout + 5.0,
                'max_redirects' => 0,
                'verify_peer' => true,
                'verify_host' => true,
            ]);

            $status = $response->getStatusCode();
            $data = $this->decodeBoundedJsonResponse($response, sprintf('[%s] User profile request failed.', $this->getName()));
        } catch (ExceptionInterface) {
            // Avoid leaking bearer tokens, URLs or infrastructure details through exceptions.
            throw new SocialAuthException(sprintf('[%s] User profile request failed.', $this->getName()));
        }

        if ($status < 200 || $status >= 300) {
            throw new SocialAuthException(sprintf('[%s] User profile request returned HTTP %d.', $this->getName(), $status));
        }

        return $data;
    }

    /**
     * Streams and decodes a JSON response while aborting as soon as MAX_RESPONSE_BYTES is exceeded.
     *
     * @return array<string, mixed>
     *
     * @throws ExceptionInterface
     */
    private function decodeBoundedJsonResponse(ResponseInterface $response, string $failureMessage): array
    {
        $headers = $response->getHeaders(false);
        $rawContentLength = $headers['content-length'][0] ?? null;
        if (is_string($rawContentLength)) {
            $trimmedLength = trim($rawContentLength);
            if ($trimmedLength !== '' && ctype_digit($trimmedLength) && (strlen($trimmedLength) > 7 || (int) $trimmedLength > self::MAX_RESPONSE_BYTES)) {
                $response->cancel();
                throw new SocialAuthException($failureMessage);
            }
        }

        $body = '';
        $bytes = 0;
        foreach ($this->httpClient->stream($response, $this->timeout) as $chunk) {
            if ($chunk->isTimeout()) {
                $response->cancel();
                throw new SocialAuthException($failureMessage);
            }

            $piece = $chunk->getContent();
            $bytes += strlen($piece);
            if ($bytes > self::MAX_RESPONSE_BYTES) {
                $response->cancel();
                throw new SocialAuthException($failureMessage);
            }

            $body .= $piece;
            if ($chunk->isLast()) {
                break;
            }
        }

        try {
            $decoded = json_decode($body, true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new SocialAuthException($failureMessage);
        }

        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new SocialAuthException($failureMessage);
        }

        return $decoded;
    }

    /**
     * @return list<string>
     */
    protected function resolveScopes(ProviderConfig $config, array $defaults): array
    {
        return $config->scopes !== [] ? $config->scopes : $defaults;
    }

    /**
     * Decodes JWT payload claims from an id_token returned directly over TLS from the token endpoint.
     * Note: Per OIDC Core 1.0 Section 3.1.3.7, direct token endpoint TLS responses are trusted without re-fetching JWKS,
     * while issuer/audience/nonce are still verified.
     *
     * @return array<string, mixed>
     */
    protected function decodeIdTokenClaims(#[\SensitiveParameter] string $idToken): array
    {
        if ($idToken === '' || strlen($idToken) > self::MAX_ID_TOKEN_BYTES) {
            return [];
        }

        $parts = explode('.', $idToken);
        if (count($parts) !== 3 || $parts[0] === '' || $parts[1] === '' || $parts[2] === '') {
            return [];
        }

        $decodedHeader = self::base64UrlDecodeJwtPart($parts[0]);
        $decodedPayload = self::base64UrlDecodeJwtPart($parts[1]);
        $decodedSignature = self::base64UrlDecodeJwtPart($parts[2]);
        if ($decodedHeader === null || $decodedPayload === null || $decodedSignature === null || $decodedSignature === '') {
            return [];
        }

        try {
            $header = json_decode($decodedHeader, true, 8, \JSON_THROW_ON_ERROR);
            $claims = json_decode($decodedPayload, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (!is_array($header) || array_is_list($header)) {
            return [];
        }

        $alg = $header['alg'] ?? null;
        if (!is_string($alg) || !in_array($alg, self::ALLOWED_OIDC_ALGORITHMS, true)) {
            return [];
        }

        return is_array($claims) && !array_is_list($claims) ? $claims : [];
    }

    private static function base64UrlDecodeJwtPart(string $part): ?string
    {
        $remainder = strlen($part) % 4;
        if ($remainder === 1) {
            return null;
        }
        if ($remainder > 0) {
            $part .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($part, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    /**
     * Decodes and enforces fail-closed presence/validity of `id_token` from a token response.
     *
     * @param array<string, mixed> $tokenData
     *
     * @return array<string, mixed>
     */
    protected function extractAndValidateIdTokenClaims(array $tokenData, ?string $expectedNonce): array
    {
        $hasIdToken = array_key_exists('id_token', $tokenData) && $tokenData['id_token'] !== null;
        $claims = is_string($tokenData['id_token'] ?? null)
            ? $this->decodeIdTokenClaims($tokenData['id_token'])
            : [];

        if ($hasIdToken && $claims === []) {
            throw new SocialAuthException(sprintf('[%s] Invalid id_token payload.', $this->getName()));
        }

        if ($claims === [] && $expectedNonce !== null && $expectedNonce !== '') {
            throw new SocialAuthException(sprintf('[%s] Missing or invalid id_token for nonce verification.', $this->getName()));
        }

        return $claims;
    }

    protected function verifyOidcNonce(?string $expectedNonce, array $claims): void
    {
        if ($expectedNonce === null || $expectedNonce === '') {
            return;
        }

        $actualNonce = $claims['nonce'] ?? null;
        if (!is_string($actualNonce) || !hash_equals($expectedNonce, $actualNonce)) {
            throw new SocialAuthException(sprintf('[%s] OpenID Connect nonce verification failed.', $this->getName()));
        }
    }

    /**
     * Validates OIDC audience (`aud`) per OIDC Core 1.0 Section 3.1.3.7 (string or array + `azp`).
     *
     * @param array<string, mixed> $claims
     */
    protected function verifyOidcAudience(array $claims, string $expectedClientId): void
    {
        $aud = $claims['aud'] ?? null;
        if (is_string($aud)) {
            if (!hash_equals($expectedClientId, $aud)) {
                throw new SocialAuthException(sprintf('[%s] Invalid OpenID Connect audience.', $this->getName()));
            }

            return;
        }

        if (is_array($aud) && $aud !== []) {
            $matched = false;
            foreach ($aud as $entry) {
                if (!is_string($entry)) {
                    throw new SocialAuthException(sprintf('[%s] Invalid OpenID Connect audience.', $this->getName()));
                }
                if (hash_equals($expectedClientId, $entry)) {
                    $matched = true;
                }
            }

            if (!$matched) {
                throw new SocialAuthException(sprintf('[%s] Invalid OpenID Connect audience.', $this->getName()));
            }

            if (count($aud) > 1) {
                $azp = $claims['azp'] ?? null;
                if (!is_string($azp) || !hash_equals($expectedClientId, $azp)) {
                    throw new SocialAuthException(sprintf('[%s] Invalid OpenID Connect authorized party.', $this->getName()));
                }
            }

            return;
        }

        throw new SocialAuthException(sprintf('[%s] Invalid OpenID Connect audience.', $this->getName()));
    }

    /**
     * @param array<string, mixed> $claims
     */
    protected function verifyOidcTimestamps(array $claims): void
    {
        $now = time();

        $exp = $claims['exp'] ?? null;
        if (!self::isValidNumericTimestamp($exp)) {
            throw new SocialAuthException(sprintf('[%s] OpenID Connect exp claim is missing or invalid.', $this->getName()));
        }
        if (($exp + self::OIDC_CLOCK_LEEWAY_SECONDS) < $now) {
            throw new SocialAuthException(sprintf('[%s] OpenID Connect id_token has expired.', $this->getName()));
        }

        if (isset($claims['nbf'])) {
            $nbf = $claims['nbf'];
            if (!self::isValidNumericTimestamp($nbf)) {
                throw new SocialAuthException(sprintf('[%s] OpenID Connect nbf claim is invalid.', $this->getName()));
            }
            if (($nbf - self::OIDC_CLOCK_LEEWAY_SECONDS) > $now) {
                throw new SocialAuthException(sprintf('[%s] OpenID Connect id_token is not yet valid.', $this->getName()));
            }
        }

        if (isset($claims['iat'])) {
            $iat = $claims['iat'];
            if (!self::isValidNumericTimestamp($iat)) {
                throw new SocialAuthException(sprintf('[%s] OpenID Connect iat claim is invalid.', $this->getName()));
            }
            if (($iat - self::OIDC_CLOCK_LEEWAY_SECONDS) > $now) {
                throw new SocialAuthException(sprintf('[%s] OpenID Connect id_token issued in the future.', $this->getName()));
            }
        }
    }

    protected static function isValidNumericTimestamp(mixed $value): bool
    {
        if (is_int($value)) {
            return true;
        }

        return is_float($value) && is_finite($value);
    }

    /**
     * Resolves email and email_verified from the same claim source so an unverified
     * email in userinfo cannot inherit email_verified=true from a different email in id_token.
     *
     * @param array<string, mixed> $primary
     * @param array<string, mixed> $fallback
     *
     * @return array{0: ?string, 1: bool}
     */
    protected function resolveVerifiedEmail(array $primary, array $fallback): array
    {
        $primaryEmail = $this->normalizeEmail($primary['email'] ?? null);
        if ($primaryEmail !== null) {
            return [$primaryEmail, ($primary['email_verified'] ?? false) === true];
        }

        $fallbackEmail = $this->normalizeEmail($fallback['email'] ?? null);
        if ($fallbackEmail !== null) {
            return [$fallbackEmail, ($fallback['email_verified'] ?? false) === true];
        }

        return [null, false];
    }

    /**
     * Ensures userinfo and id_token belong to the same subject when both endpoints return sub.
     *
     * @param array<string, mixed> $userInfo
     * @param array<string, mixed> $idTokenClaims
     */
    protected function verifyOidcSubjectMatch(array $userInfo, array $idTokenClaims): void
    {
        $userSub = $this->nullableString($userInfo['sub'] ?? null);
        $tokenSub = $this->nullableString($idTokenClaims['sub'] ?? null);

        if ($userSub !== null && $tokenSub !== null && !hash_equals($tokenSub, $userSub)) {
            throw new SocialAuthException(sprintf('[%s] OpenID Connect subject mismatch.', $this->getName()));
        }
    }

    protected function requireValidSubject(mixed $value, string $fieldLabel = 'sub'): string
    {
        if (!is_string($value)) {
            throw new SocialAuthException(sprintf('[%s] Missing user identifier (%s).', $this->getName(), $fieldLabel));
        }

        $trimmed = trim($value);
        if ($trimmed === '' || strlen($trimmed) > 255 || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            throw new SocialAuthException(sprintf('[%s] Missing user identifier (%s).', $this->getName(), $fieldLabel));
        }

        return $trimmed;
    }

    protected function nullableString(mixed $value, int $maxLength = 255): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $value));
        if ($cleaned === '') {
            return null;
        }

        return mb_substr($cleaned, 0, $maxLength, 'UTF-8');
    }

    protected function normalizeEmail(mixed $value): ?string
    {
        return SocialUserProfile::sanitizeEmail($value);
    }
}
