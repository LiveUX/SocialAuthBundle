<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Service;

use LiveUX\SocialAuthBundle\Contract\OAuthProviderInterface;
use LiveUX\SocialAuthBundle\Contract\ProviderConfigProviderInterface;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;

final class SocialAuthManager implements ResetInterface
{
    private const string SESSION_KEY_PREFIX = '_liveux_social_auth.';
    private const string RELAY_CACHE_PREFIX = 'liveux_oauth_relay_';
    private const string FB_DELETION_REPLAY_PREFIX = 'liveux_fb_del_';
    private const int RELAY_TTL_SECONDS = 30;
    private const int FB_DELETION_REPLAY_TTL_SECONDS = 86700;
    private const int MAX_STATE_LENGTH = 128;
    private const int MAX_CODE_LENGTH = 2048;
    private const int MAX_ERROR_LENGTH = 128;
    private const array QUERY_ONLY_PROVIDERS = ['google', 'facebook', 'linkedin', 'microsoft'];

    /** @var array<string, OAuthProviderInterface> */
    private array $providers = [];

    /** @var array<string, ProviderConfig> */
    private array $configs = [];

    /** @var array<string, ProviderConfig|false> */
    private array $dynamicConfigCache = [];

    /**
     * @param iterable<OAuthProviderInterface> $providers
     * @param array<string, array{enabled?: bool, client_id?: string, client_secret?: string, scopes?: list<string>}> $providerConfigs
     */
    public function __construct(
        iterable $providers,
        array $providerConfigs,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly string $callbackRouteName = 'liveux_social_auth_callback',
        private readonly ?ProviderConfigProviderInterface $configProvider = null,
        private readonly ?CacheItemPoolInterface $cachePool = null,
    ) {
        foreach ($providers as $provider) {
            $name = $provider->getName();
            if (trim($name) === '') {
                throw new \LogicException('Social auth provider name cannot be empty.');
            }
            if (isset($this->providers[$name])) {
                throw new \LogicException(sprintf('Duplicate social auth provider registered for "%s".', $name));
            }
            $this->providers[$name] = $provider;

            $raw = $providerConfigs[$name] ?? [];
            $rawScopes = is_array($raw['scopes'] ?? null) ? $raw['scopes'] : [];

            $this->configs[$name] = self::sanitizeProviderConfig(
                $name,
                new ProviderConfig(
                    name: $name,
                    enabled: (bool) ($raw['enabled'] ?? false),
                    clientId: (string) ($raw['client_id'] ?? ''),
                    clientSecret: (string) ($raw['client_secret'] ?? ''),
                    scopes: $rawScopes,
                ),
            );
        }
    }

    public function reset(): void
    {
        $this->dynamicConfigCache = [];
    }

    public function clearConfigCache(): void
    {
        $this->dynamicConfigCache = [];
    }

    /**
     * @return list<array{name: string, label: string}>
     */
    public function getEnabledProviders(): array
    {
        $enabled = [];
        foreach ($this->providers as $name => $provider) {
            if ($this->resolveConfig($name)?->isConfigured() === true) {
                $enabled[] = [
                    'name' => $name,
                    'label' => $provider->getLabel(),
                ];
            }
        }

        return $enabled;
    }

    public function isProviderEnabled(string $name): bool
    {
        return isset($this->providers[$name]) && $this->resolveConfig($name)?->isConfigured() === true;
    }

    public function getProvider(string $name): OAuthProviderInterface
    {
        if (!isset($this->providers[$name])) {
            throw new SocialAuthException(sprintf('Unknown social auth provider "%s".', $name));
        }

        return $this->providers[$name];
    }

    public function getProviderConfig(string $name): ProviderConfig
    {
        $config = $this->resolveConfig($name);
        if ($config === null) {
            throw new SocialAuthException(sprintf('Unknown social auth provider "%s".', $name));
        }

        return $config;
    }

    private function resolveConfig(string $name): ?ProviderConfig
    {
        if ($this->configProvider !== null) {
            if (array_key_exists($name, $this->dynamicConfigCache)) {
                $cached = $this->dynamicConfigCache[$name];
                if ($cached instanceof ProviderConfig) {
                    return $cached;
                }

                return $this->configs[$name] ?? null;
            }

            $dynamic = $this->configProvider->getProviderConfig($name);
            $sanitized = $dynamic !== null ? self::sanitizeProviderConfig($name, $dynamic) : null;
            $this->dynamicConfigCache[$name] = $sanitized ?? false;
            if ($sanitized !== null) {
                return $sanitized;
            }
        }

        return $this->configs[$name] ?? null;
    }

    private static function sanitizeProviderConfig(string $expectedName, ProviderConfig $config): ProviderConfig
    {
        $scopes = [];
        foreach ($config->scopes as $scope) {
            if (is_string($scope)) {
                $trimmedScope = trim($scope);
                if ($trimmedScope !== '' && preg_match('/\s|[\x00-\x1F\x7F]/', $trimmedScope) !== 1) {
                    $scopes[] = $trimmedScope;
                }
            }
        }

        $clientId = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $config->clientId));
        $clientSecret = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $config->clientSecret));

        return new ProviderConfig(
            name: $expectedName,
            enabled: $config->enabled,
            clientId: $clientId,
            clientSecret: $clientSecret,
            scopes: $scopes,
        );
    }

    public function startAuthorization(string $providerName, Request $request): string
    {
        $provider = $this->getProvider($providerName);
        $config = $this->getProviderConfig($providerName);
        if (!$config->isConfigured()) {
            throw new SocialAuthException(sprintf('Social auth provider "%s" is not enabled or configured.', $providerName));
        }

        $state = bin2hex(random_bytes(32));
        $codeVerifier = null;
        $codeChallenge = null;
        $nonce = null;

        if ($provider->supportsPkce()) {
            $codeVerifier = self::generateCodeVerifier();
            $codeChallenge = self::generateCodeChallenge($codeVerifier);
        }

        if ($provider->supportsNonce()) {
            $nonce = bin2hex(random_bytes(16));
        }

        if (!$request->hasSession()) {
            throw new SocialAuthException('Session is required to start OAuth authorization.');
        }

        $session = $request->getSession();
        $sessionKey = self::SESSION_KEY_PREFIX . $providerName;
        $attempts = $session->get($sessionKey, []);
        $attempts = is_array($attempts) ? $attempts : [];
        $now = time();

        foreach ($attempts as $attemptState => $attempt) {
            $createdAt = is_array($attempt) && is_int($attempt['created_at'] ?? null) ? $attempt['created_at'] : 0;
            if ($createdAt <= 0 || ($now - $createdAt) > 600) {
                unset($attempts[$attemptState]);
            }
        }

        // Bound session growth while allowing multiple login tabs for the same provider.
        while (count($attempts) >= 5) {
            $oldestState = null;
            $oldestCreatedAt = PHP_INT_MAX;
            foreach ($attempts as $attemptState => $attempt) {
                $createdAt = is_array($attempt) && is_int($attempt['created_at'] ?? null) ? $attempt['created_at'] : 0;
                if ($createdAt < $oldestCreatedAt) {
                    $oldestState = $attemptState;
                    $oldestCreatedAt = $createdAt;
                }
            }

            if ($oldestState === null) {
                break;
            }

            unset($attempts[$oldestState]);
        }

        $attempts[$state] = [
            'code_verifier' => $codeVerifier,
            'nonce' => $nonce,
            'config_fp' => hash('sha256', $config->clientId),
            'created_at' => $now,
        ];
        $session->set($sessionKey, $attempts);

        $redirectUri = $this->generateCallbackUrl($providerName);

        return $provider->buildAuthorizationUrl(
            config: $config,
            redirectUri: $redirectUri,
            state: $state,
            codeChallenge: $codeChallenge,
            nonce: $nonce,
        );
    }

    /**
     * Stages a cross-site `form_post` callback (such as Sign in with Apple) into a 30-second single-use
     * cache relay when the browser withheld the `SameSite=Lax` session cookie on the cross-site POST.
     */
    public function stageFormPostRelayIfNeeded(string $providerName, Request $request): ?string
    {
        if (!$request->isMethod('POST')) {
            return null;
        }

        if (in_array($providerName, self::QUERY_ONLY_PROVIDERS, true)) {
            throw new SocialAuthException('OAuth provider does not accept POST callbacks.');
        }

        $this->getProvider($providerName);
        $config = $this->getProviderConfig($providerName);
        if (!$config->isConfigured()) {
            throw new SocialAuthException(sprintf('Social auth provider "%s" is not enabled or configured.', $providerName));
        }

        $state = self::extractScalarCallbackParam($request, 'state', self::MAX_STATE_LENGTH);
        if (preg_match('/^[0-9a-f]{64}$/', $state) !== 1) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        // Never call $session->get() when no session cookie was sent on a cross-site POST,
        // otherwise Symfony starts a new empty session and emits Set-Cookie that overwrites the user's real session.
        if ($request->hasSession() && ($request->hasPreviousSession() || $request->getSession()->isStarted())) {
            $attempts = $request->getSession()->get(self::SESSION_KEY_PREFIX . $providerName, []);
            if (is_array($attempts) && isset($attempts[$state])) {
                return null;
            }
        }

        if ($this->cachePool === null) {
            return null;
        }

        $code = self::extractScalarCallbackParam($request, 'code', self::MAX_CODE_LENGTH);
        $error = self::extractScalarCallbackParam($request, 'error', self::MAX_ERROR_LENGTH);
        if ($code === '' && $error === '') {
            throw new SocialAuthException('Missing OAuth authorization code.');
        }

        $relayToken = bin2hex(random_bytes(32));
        $plaintext = json_encode([
            'provider' => $providerName,
            'state' => $state,
            'code' => $code,
            'error' => $error,
            'user' => $providerName === 'apple' ? self::extractScalarCallbackParam($request, 'user', 4096) : '',
        ], \JSON_THROW_ON_ERROR);

        $item = $this->cachePool->getItem(self::RELAY_CACHE_PREFIX . hash('sha256', 'key:' . $relayToken));
        $item->set([
            'ciphertext' => self::encryptRelayPayload($plaintext, $relayToken),
            'expires_at' => time() + self::RELAY_TTL_SECONDS,
        ]);
        $item->expiresAfter(self::RELAY_TTL_SECONDS);

        if (!$this->cachePool->save($item)) {
            throw new SocialAuthException('Unable to stage OAuth callback session.');
        }

        return $this->urlGenerator->generate(
            $this->callbackRouteName,
            ['provider' => $providerName, '_relay' => $relayToken],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );
    }

    /**
     * Guards against replay of an already-processed Meta Data Deletion `signed_request` within its validity window.
     * Returns false when the exact signed request was already consumed.
     */
    public function consumeFacebookDeletionReplayGuard(string $signedRequest): bool
    {
        if ($this->cachePool === null) {
            return true;
        }

        $key = self::FB_DELETION_REPLAY_PREFIX . hash('sha256', $signedRequest);
        $item = $this->cachePool->getItem($key);
        if ($item->isHit()) {
            return false;
        }

        $item->set(time());
        $item->expiresAfter(self::FB_DELETION_REPLAY_TTL_SECONDS);

        return $this->cachePool->save($item);
    }

    public function handleCallback(string $providerName, Request $request): SocialUserProfile
    {
        if ($request->isMethod('POST') && in_array($providerName, self::QUERY_ONLY_PROVIDERS, true)) {
            throw new SocialAuthException('OAuth provider does not accept POST callbacks.');
        }

        $provider = $this->getProvider($providerName);
        $config = $this->getProviderConfig($providerName);
        if (!$config->isConfigured()) {
            throw new SocialAuthException(sprintf('Social auth provider "%s" is not enabled or configured.', $providerName));
        }

        if (!$request->hasSession()) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        $params = $this->resolveCallbackParameters($providerName, $request);
        $session = $request->getSession();
        $state = $params['state'];
        $stored = $state !== '' ? $this->consumeSessionState($session, $providerName, $state) : [];

        $expectedState = is_string($stored['state'] ?? null) ? $stored['state'] : '';
        if ($expectedState === '' || !hash_equals($expectedState, $state)) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        $createdAt = is_int($stored['created_at'] ?? null) ? $stored['created_at'] : 0;
        if ($createdAt <= 0 || (time() - $createdAt) > 600) {
            throw new SocialAuthException('OAuth authorization session has expired. Please try again.');
        }

        $configFingerprint = is_string($stored['config_fp'] ?? null) ? $stored['config_fp'] : '';
        if ($configFingerprint !== '' && !hash_equals($configFingerprint, hash('sha256', $config->clientId))) {
            throw new SocialAuthException('OAuth provider configuration changed during sign-in. Please try again.');
        }

        if ($params['error'] !== '') {
            // Do not surface the provider-controlled error_description to application handlers.
            throw new SocialAuthException('The social login provider denied the authorization request.');
        }

        $code = $params['code'];
        if ($code === '') {
            throw new SocialAuthException('Missing OAuth authorization code.');
        }

        $codeVerifier = is_string($stored['code_verifier'] ?? null) ? $stored['code_verifier'] : null;
        if ($provider->supportsPkce() && ($codeVerifier === null || $codeVerifier === '')) {
            throw new SocialAuthException('Missing PKCE verifier in OAuth session.');
        }

        $expectedNonce = is_string($stored['nonce'] ?? null) ? $stored['nonce'] : null;
        if ($provider->supportsNonce() && ($expectedNonce === null || $expectedNonce === '')) {
            throw new SocialAuthException('Missing OpenID Connect nonce in OAuth session.');
        }

        $profile = $provider->fetchUserProfile(
            config: $config,
            code: $code,
            redirectUri: $this->generateCallbackUrl($providerName),
            codeVerifier: $codeVerifier,
            expectedNonce: $expectedNonce,
        );

        return self::enrichAppleFormPostProfile($providerName, $params['user'], $profile);
    }

    /**
     * @return array{state: string, code: string, error: string, user: string}
     */
    private function resolveCallbackParameters(string $providerName, Request $request): array
    {
        if ($request->isMethod('GET')) {
            $relayToken = strtolower(self::extractScalarCallbackParam($request, '_relay', 128));
            if ($relayToken !== '') {
                return $this->consumeFormPostRelay($providerName, $relayToken);
            }
        }

        return [
            'state' => self::extractScalarCallbackParam($request, 'state', self::MAX_STATE_LENGTH),
            'code' => self::extractScalarCallbackParam($request, 'code', self::MAX_CODE_LENGTH),
            'error' => self::extractScalarCallbackParam($request, 'error', self::MAX_ERROR_LENGTH),
            'user' => $providerName === 'apple' && $request->isMethod('POST')
                ? self::extractScalarCallbackParam($request, 'user', 4096)
                : '',
        ];
    }

    /**
     * @return array{state: string, code: string, error: string, user: string}
     */
    private function consumeFormPostRelay(string $providerName, #[\SensitiveParameter] string $relayToken): array
    {
        if ($this->cachePool === null || preg_match('/^[0-9a-f]{64}$/', $relayToken) !== 1) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        $key = self::RELAY_CACHE_PREFIX . hash('sha256', 'key:' . $relayToken);
        $item = $this->cachePool->getItem($key);
        if (!$item->isHit()) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        $envelope = $item->get();
        $this->cachePool->deleteItem($key);

        if (!is_array($envelope)) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        $expiresAt = is_int($envelope['expires_at'] ?? null) ? $envelope['expires_at'] : 0;
        if ($expiresAt <= time()) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        $ciphertext = is_string($envelope['ciphertext'] ?? null) ? $envelope['ciphertext'] : '';
        $plaintext = $ciphertext !== '' ? self::decryptRelayPayload($ciphertext, $relayToken) : null;
        if ($plaintext === null) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        try {
            $data = json_decode($plaintext, true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        if (!is_array($data) || ($data['provider'] ?? null) !== $providerName) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        return [
            'state' => is_string($data['state'] ?? null) ? $data['state'] : '',
            'code' => is_string($data['code'] ?? null) ? $data['code'] : '',
            'error' => is_string($data['error'] ?? null) ? $data['error'] : '',
            'user' => is_string($data['user'] ?? null) ? $data['user'] : '',
        ];
    }

    private static function encryptRelayPayload(#[\SensitiveParameter] string $plaintext, #[\SensitiveParameter] string $relayToken): string
    {
        $rawToken = hex2bin($relayToken);
        if ($rawToken === false) {
            throw new SocialAuthException('Unable to stage OAuth callback session.');
        }

        $key = hash_hkdf('sha256', $rawToken, 32, 'liveux-oauth-relay-aead-v1');
        if (\function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

            return 's1:' . base64_encode($nonce . sodium_crypto_secretbox($plaintext, $nonce, $key));
        }

        if (\function_exists('openssl_encrypt')) {
            $iv = random_bytes(12);
            $tag = '';
            $encrypted = openssl_encrypt($plaintext, 'aes-256-gcm', $key, \OPENSSL_RAW_DATA, $iv, $tag, '', 16);
            if ($encrypted !== false && strlen($tag) === 16) {
                return 'o1:' . base64_encode($iv . $tag . $encrypted);
            }
        }

        throw new SocialAuthException('No AEAD cipher extension (sodium or openssl) is available.');
    }

    private static function decryptRelayPayload(string $ciphertext, #[\SensitiveParameter] string $relayToken): ?string
    {
        $rawToken = hex2bin($relayToken);
        if ($rawToken === false) {
            return null;
        }

        $key = hash_hkdf('sha256', $rawToken, 32, 'liveux-oauth-relay-aead-v1');
        if (str_starts_with($ciphertext, 's1:') && \function_exists('sodium_crypto_secretbox_open')) {
            $decoded = base64_decode(substr($ciphertext, 3), true);
            if ($decoded === false || strlen($decoded) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
                return null;
            }
            $nonce = substr($decoded, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $box = substr($decoded, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $opened = sodium_crypto_secretbox_open($box, $nonce, $key);

            return $opened === false ? null : $opened;
        }

        if (str_starts_with($ciphertext, 'o1:') && \function_exists('openssl_decrypt')) {
            $decoded = base64_decode(substr($ciphertext, 3), true);
            if ($decoded === false || strlen($decoded) <= 28) {
                return null;
            }
            $iv = substr($decoded, 0, 12);
            $tag = substr($decoded, 12, 16);
            $enc = substr($decoded, 28);
            $opened = openssl_decrypt($enc, 'aes-256-gcm', $key, \OPENSSL_RAW_DATA, $iv, $tag);

            return $opened === false ? null : $opened;
        }

        return null;
    }

    /**
     * Apple only sends the user's name in a `form_post` `user` JSON parameter on the very first authorization.
     */
    private static function enrichAppleFormPostProfile(string $providerName, string $rawUser, SocialUserProfile $profile): SocialUserProfile
    {
        if ($providerName !== 'apple' || $rawUser === '' || $profile->firstName !== null || $profile->lastName !== null) {
            return $profile;
        }

        try {
            $decoded = json_decode($rawUser, true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $profile;
        }

        if (!is_array($decoded) || !is_array($decoded['name'] ?? null)) {
            return $profile;
        }

        $nameData = $decoded['name'];
        $first = is_string($nameData['firstName'] ?? null)
            ? mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $nameData['firstName'])), 0, 128, 'UTF-8')
            : '';
        $last = is_string($nameData['lastName'] ?? null)
            ? mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $nameData['lastName'])), 0, 128, 'UTF-8')
            : '';

        if ($first === '' && $last === '') {
            return $profile;
        }

        $fullName = trim($first . ' ' . $last);

        return new SocialUserProfile(
            provider: $profile->provider,
            providerUserId: $profile->providerUserId,
            email: $profile->email,
            emailVerified: $profile->emailVerified,
            firstName: $first !== '' ? $first : null,
            lastName: $last !== '' ? $last : null,
            displayName: $fullName !== '' ? mb_substr($fullName, 0, 255, 'UTF-8') : $profile->displayName,
            avatarUrl: $profile->avatarUrl,
            rawClaims: $profile->rawClaims,
        );
    }

    private static function extractScalarCallbackParam(Request $request, string $key, int $maxLength): string
    {
        $source = $request->isMethod('POST') ? $request->request->all() : $request->query->all();
        $raw = $source[$key] ?? null;
        if (!is_string($raw)) {
            return '';
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || strlen($trimmed) > $maxLength) {
            return '';
        }

        return $trimmed;
    }

    public function generateCallbackUrl(string $providerName): string
    {
        return $this->urlGenerator->generate(
            $this->callbackRouteName,
            ['provider' => $providerName],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function consumeSessionState(SessionInterface $session, string $providerName, string $state): array
    {
        $key = self::SESSION_KEY_PREFIX . $providerName;
        $attempts = $session->get($key, []);
        if (!is_array($attempts)) {
            $session->remove($key);

            return [];
        }

        $stored = $attempts[$state] ?? null;
        unset($attempts[$state]);
        if ($attempts === []) {
            $session->remove($key);
        } else {
            $session->set($key, $attempts);
        }

        return is_array($stored) ? ['state' => $state] + $stored : [];
    }

    private static function generateCodeVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function generateCodeChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}
