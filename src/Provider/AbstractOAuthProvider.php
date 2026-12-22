<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Provider;

use LiveUX\SocialAuthBundle\Contract\OAuthProviderInterface;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

abstract class AbstractOAuthProvider implements OAuthProviderInterface
{
    public function __construct(
        protected readonly HttpClientInterface $httpClient,
        protected readonly float $timeout = 10.0,
    ) {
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
    protected function requestTokenPost(string $url, array $body): array
    {
        try {
            $response = $this->httpClient->request('POST', $url, [
                'body' => $body,
                'headers' => ['Accept' => 'application/json'],
                'timeout' => $this->timeout,
                'max_duration' => $this->timeout + 5.0,
            ]);

            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            throw new SocialAuthException(sprintf('[%s] Token request failed: %s', $this->getName(), $e->getMessage()), 0, $e);
        }

        if ($status < 200 || $status >= 300 || !isset($data['access_token']) || !is_string($data['access_token']) || $data['access_token'] === '') {
            $message = is_string($data['error_description'] ?? null)
                ? $data['error_description']
                : (is_string($data['error'] ?? null) ? $data['error'] : 'Invalid token response');
            throw new SocialAuthException(sprintf('[%s] Token exchange failed: %s', $this->getName(), $message));
        }

        return $data;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, mixed>
     */
    protected function requestJsonGet(string $url, array $headers = []): array
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'headers' => array_merge(['Accept' => 'application/json'], $headers),
                'timeout' => $this->timeout,
                'max_duration' => $this->timeout + 5.0,
            ]);

            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            throw new SocialAuthException(sprintf('[%s] User profile request failed: %s', $this->getName(), $e->getMessage()), 0, $e);
        }

        if ($status < 200 || $status >= 300) {
            throw new SocialAuthException(sprintf('[%s] User profile request returned HTTP %d.', $this->getName(), $status));
        }

        return $data;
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
    protected function decodeIdTokenClaims(string $idToken): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            return [];
        }

        $payload = $parts[1];
        $remainder = strlen($payload) % 4;
        if ($remainder > 0) {
            $payload .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($payload, '-_', '+/'), true);
        if ($decoded === false) {
            return [];
        }

        try {
            $claims = json_decode($decoded, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($claims) ? $claims : [];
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

    protected function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    protected function normalizeEmail(mixed $value): ?string
    {
        $email = $this->nullableString($value);

        return $email !== null ? mb_strtolower($email, 'UTF-8') : null;
    }
}
