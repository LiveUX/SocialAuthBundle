<?php

declare(strict_types=1);

use LiveUX\SocialAuthBundle\Contract\SocialUserHandlerInterface;
use LiveUX\SocialAuthBundle\Controller\SocialAuthController;
use LiveUX\SocialAuthBundle\Provider\AppleProvider;
use LiveUX\SocialAuthBundle\Provider\FacebookProvider;
use LiveUX\SocialAuthBundle\Provider\GoogleProvider;
use LiveUX\SocialAuthBundle\Provider\LinkedInProvider;
use LiveUX\SocialAuthBundle\Provider\MicrosoftProvider;
use LiveUX\SocialAuthBundle\Service\PasswordlessService;
use LiveUX\SocialAuthBundle\Service\SocialAuthManager;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(GoogleProvider::class)
        ->args([
            '$httpClient' => service(HttpClientInterface::class),
            '$timeout' => 10.0,
        ])
        ->tag('liveux_social_auth.provider');

    $services->set(FacebookProvider::class)
        ->args([
            '$httpClient' => service(HttpClientInterface::class),
            '$timeout' => 10.0,
        ])
        ->tag('liveux_social_auth.provider');

    $services->set(LinkedInProvider::class)
        ->args([
            '$httpClient' => service(HttpClientInterface::class),
            '$timeout' => 10.0,
        ])
        ->tag('liveux_social_auth.provider');

    $services->set(MicrosoftProvider::class)
        ->args([
            '$httpClient' => service(HttpClientInterface::class),
            '$timeout' => 10.0,
        ])
        ->tag('liveux_social_auth.provider');

    $services->set(AppleProvider::class)
        ->args([
            '$httpClient' => service(HttpClientInterface::class),
            '$timeout' => 10.0,
        ])
        ->tag('liveux_social_auth.provider');

    $services->set(PasswordlessService::class)
        ->args([
            '$cachePool' => service('cache.app'),
            '$ttlSeconds' => 300,
            '$maxAttempts' => 5,
        ]);

    $services->set(SocialAuthManager::class)
        ->args([
            '$providers' => tagged_iterator('liveux_social_auth.provider'),
            '$providerConfigs' => [],
            '$urlGenerator' => service(UrlGeneratorInterface::class),
            '$callbackRouteName' => 'liveux_social_auth_callback',
            '$configProvider' => null,
            '$cachePool' => service('cache.app'),
        ])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set(SocialAuthController::class)
        ->public()
        ->args([
            '$manager' => service(SocialAuthManager::class),
            '$userHandler' => service(SocialUserHandlerInterface::class),
            '$rateLimiter' => null,
        ])
        ->tag('controller.service_arguments');
};
