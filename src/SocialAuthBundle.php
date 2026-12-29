<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle;

use LiveUX\SocialAuthBundle\Contract\OAuthProviderInterface;
use LiveUX\SocialAuthBundle\Contract\SocialUserHandlerInterface;
use LiveUX\SocialAuthBundle\Controller\SocialAuthController;
use LiveUX\SocialAuthBundle\DependencyInjection\Configuration;
use LiveUX\SocialAuthBundle\Provider\AppleProvider;
use LiveUX\SocialAuthBundle\Provider\FacebookProvider;
use LiveUX\SocialAuthBundle\Provider\GoogleProvider;
use LiveUX\SocialAuthBundle\Provider\LinkedInProvider;
use LiveUX\SocialAuthBundle\Provider\MicrosoftProvider;
use LiveUX\SocialAuthBundle\Service\PasswordlessService;
use LiveUX\SocialAuthBundle\Service\SocialAuthManager;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\RateLimiter\RateLimiterFactory;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

final class SocialAuthBundle extends AbstractBundle
{
    public const string VERSION = '0.1.0';

    protected string $extensionAlias = Configuration::ALIAS;

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $definition->rootNode();
        (new Configuration())->configureRootNode($rootNode);
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('twig')) {
            return;
        }

        $templatesPath = $this->getPath() . '/templates';
        if (!is_dir($templatesPath)) {
            return;
        }

        $builder->prependExtensionConfig('twig', [
            'paths' => [
                $templatesPath => 'LiveUXSocialAuth',
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');

        $builder->registerForAutoconfiguration(OAuthProviderInterface::class)
            ->addTag('liveux_social_auth.provider');

        $services = $container->services();
        $timeout = (float) ($config['http_timeout'] ?? 10.0);

        foreach ([GoogleProvider::class, FacebookProvider::class, LinkedInProvider::class, MicrosoftProvider::class, AppleProvider::class] as $providerClass) {
            $services->get($providerClass)->arg('$timeout', $timeout);
        }

        $pwlessConfig = is_array($config['passwordless'] ?? null) ? $config['passwordless'] : [];
        $cachePoolServiceId = trim((string) ($pwlessConfig['cache_pool'] ?? 'cache.app'));
        $services->get(PasswordlessService::class)
            ->arg('$cachePool', service($cachePoolServiceId))
            ->arg('$ttlSeconds', (int) ($pwlessConfig['ttl_seconds'] ?? 300))
            ->arg('$maxAttempts', (int) ($pwlessConfig['max_attempts'] ?? 5));

        $providersConfig = is_array($config['providers'] ?? null) ? $config['providers'] : [];
        $configProviderId = $config['config_provider'] ?? null;
        $configProviderRef = is_string($configProviderId) && trim($configProviderId) !== ''
            ? service(trim($configProviderId))
            : null;

        $services->get(SocialAuthManager::class)
            ->arg('$providerConfigs', $providersConfig)
            ->arg('$callbackRouteName', trim((string) ($config['callback_route_name'] ?? 'liveux_social_auth_callback')))
            ->arg('$configProvider', $configProviderRef)
            ->arg('$cachePool', service($cachePoolServiceId));

        $handlerId = trim((string) $config['user_handler']);
        $services->alias(SocialUserHandlerInterface::class, $handlerId);

        $rateLimiterRef = null;
        $rateLimiterId = $config['rate_limiter'] ?? null;
        if (is_string($rateLimiterId) && trim($rateLimiterId) !== '') {
            if (!class_exists(RateLimiterFactory::class)) {
                throw new \LogicException('Configuring "liveux_social_auth.rate_limiter" requires "symfony/rate-limiter".');
            }
            $rateLimiterRef = service(trim($rateLimiterId));
        }

        $services->get(SocialAuthController::class)
            ->arg('$rateLimiter', $rateLimiterRef);
    }
}
