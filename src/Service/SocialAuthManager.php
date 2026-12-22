<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Service;

use LiveUX\SocialAuthBundle\Contract\OAuthProviderInterface;
use LiveUX\SocialAuthBundle\Contract\ProviderConfigProviderInterface;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SocialAuthManager
{
    private const string SESSION_KEY_PREFIX = '_liveux_social_auth.';

    /** @var array<string, OAuthProviderInterface> */
    private array $providers = [];

    /** @var array<string, ProviderConfig> */
    private array $configs = [];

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
    ) {
        foreach ($providers as $provider) {
            $name = $provider->getName();
            $this->providers[$name] = $provider;

            $raw = $providerConfigs[$name] ?? [];
            $scopes = [];
            if (is_array($raw['scopes'] ?? null)) {
                foreach ($raw['scopes'] as $scope) {
                    if (is_string($scope) && trim($scope) !== '') {
                        $scopes[] = trim($scope);
                    }
                }
            }

            $this->configs[$name] = new ProviderConfig(
                name: $name,
                enabled: (bool) ($raw['enabled'] ?? false),
                clientId: trim((string) ($raw['client_id'] ?? '')),
                clientSecret: trim((string) ($raw['client_secret'] ?? '')),
                scopes: $scopes,
            );
        }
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
            $dynamic = $this->configProvider->getProviderConfig($name);
            if ($dynamic !== null) {
                return $dynamic;
            }
        }

        return $this->configs[$name] ?? null;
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

        $session = $request->getSession();
        $session->set(self::SESSION_KEY_PREFIX . $providerName, [
            'state' => $state,
            'code_verifier' => $codeVerifier,
            'nonce' => $nonce,
            'created_at' => time(),
        ]);

        $redirectUri = $this->generateCallbackUrl($providerName);

        return $provider->buildAuthorizationUrl(
            config: $config,
            redirectUri: $redirectUri,
            state: $state,
            codeChallenge: $codeChallenge,
            nonce: $nonce,
        );
    }

    public function handleCallback(string $providerName, Request $request): SocialUserProfile
    {
        $provider = $this->getProvider($providerName);
        $config = $this->getProviderConfig($providerName);
        if (!$config->isConfigured()) {
            throw new SocialAuthException(sprintf('Social auth provider "%s" is not enabled or configured.', $providerName));
        }

        $session = $request->getSession();
        $stored = $this->consumeSessionState($session, $providerName);

        $error = $request->query->getString('error');
        if ($error !== '') {
            $description = $request->query->getString('error_description');
            throw new SocialAuthException($description !== '' ? $description : $error);
        }

        $state = $request->query->getString('state');
        $expectedState = is_string($stored['state'] ?? null) ? $stored['state'] : '';
        if ($expectedState === '' || $state === '' || !hash_equals($expectedState, $state)) {
            throw new SocialAuthException('Invalid or expired OAuth state parameter.');
        }

        $createdAt = is_int($stored['created_at'] ?? null) ? $stored['created_at'] : 0;
        if ($createdAt <= 0 || (time() - $createdAt) > 600) {
            throw new SocialAuthException('OAuth authorization session has expired. Please try again.');
        }

        $code = $request->query->getString('code');
        if ($code === '') {
            throw new SocialAuthException('Missing OAuth authorization code.');
        }

        $codeVerifier = is_string($stored['code_verifier'] ?? null) ? $stored['code_verifier'] : null;
        $expectedNonce = is_string($stored['nonce'] ?? null) ? $stored['nonce'] : null;

        return $provider->fetchUserProfile(
            config: $config,
            code: $code,
            redirectUri: $this->generateCallbackUrl($providerName),
            codeVerifier: $codeVerifier,
            expectedNonce: $expectedNonce,
        );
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
    private function consumeSessionState(SessionInterface $session, string $providerName): array
    {
        $key = self::SESSION_KEY_PREFIX . $providerName;
        $stored = $session->get($key);
        $session->remove($key);

        return is_array($stored) ? $stored : [];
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
