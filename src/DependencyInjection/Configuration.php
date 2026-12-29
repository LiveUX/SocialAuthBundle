<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\DependencyInjection;

use LiveUX\SocialAuthBundle\Enum\SocialProvider;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public const string ALIAS = 'liveux_social_auth';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder(self::ALIAS);
        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $treeBuilder->getRootNode();
        $this->configureRootNode($rootNode);

        return $treeBuilder;
    }

    public function configureRootNode(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->scalarNode('user_handler')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info('Service ID implementing LiveUX\SocialAuthBundle\Contract\SocialUserHandlerInterface.')
                ->end()
                ->scalarNode('config_provider')
                    ->defaultNull()
                    ->info('Optional service ID implementing ProviderConfigProviderInterface (e.g. database/admin panel settings).')
                ->end()
                ->scalarNode('callback_route_name')
                    ->defaultValue('liveux_social_auth_callback')
                    ->cannotBeEmpty()
                ->end()
                ->floatNode('http_timeout')
                    ->defaultValue(10.0)
                    ->min(1.0)
                    ->max(60.0)
                ->end()
                ->scalarNode('rate_limiter')
                    ->defaultNull()
                    ->info('Optional symfony/rate-limiter factory service ID (e.g. limiter.sosyal_giris).')
                ->end()
                ->arrayNode('passwordless')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('cache_pool')->defaultValue('cache.app')->cannotBeEmpty()->end()
                        ->integerNode('ttl_seconds')->defaultValue(300)->min(60)->max(3600)->end()
                        ->integerNode('max_attempts')->defaultValue(5)->min(1)->max(20)->end()
                    ->end()
                ->end()
                ->arrayNode('providers')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('google')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->end()
                                ->scalarNode('client_id')->defaultValue('')->end()
                                ->scalarNode('client_secret')->defaultValue('')->end()
                                ->arrayNode('scopes')
                                    ->scalarPrototype()->end()
                                    ->defaultValue(SocialProvider::GOOGLE->defaultScopes())
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('facebook')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->end()
                                ->scalarNode('client_id')->defaultValue('')->end()
                                ->scalarNode('client_secret')->defaultValue('')->end()
                                ->arrayNode('scopes')
                                    ->scalarPrototype()->end()
                                    ->defaultValue(SocialProvider::FACEBOOK->defaultScopes())
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('linkedin')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->end()
                                ->scalarNode('client_id')->defaultValue('')->end()
                                ->scalarNode('client_secret')->defaultValue('')->end()
                                ->arrayNode('scopes')
                                    ->scalarPrototype()->end()
                                    ->defaultValue(SocialProvider::LINKEDIN->defaultScopes())
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('microsoft')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->end()
                                ->scalarNode('client_id')->defaultValue('')->end()
                                ->scalarNode('client_secret')->defaultValue('')->end()
                                ->arrayNode('scopes')
                                    ->scalarPrototype()->end()
                                    ->defaultValue(SocialProvider::MICROSOFT->defaultScopes())
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('apple')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->end()
                                ->scalarNode('client_id')->defaultValue('')->end()
                                ->scalarNode('client_secret')->defaultValue('')->end()
                                ->arrayNode('scopes')
                                    ->scalarPrototype()->end()
                                    ->defaultValue(SocialProvider::APPLE->defaultScopes())
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }
}
