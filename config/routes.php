<?php

declare(strict_types=1);

use LiveUX\SocialAuthBundle\Controller\SocialAuthController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('liveux_social_auth_start', '/uyelik/sosyal/{provider}/baslat')
        ->controller([SocialAuthController::class, 'start'])
        ->requirements(['provider' => '[a-z0-9_-]{1,32}'])
        ->methods(['GET']);

    $routes->add('liveux_social_auth_callback', '/uyelik/sosyal/{provider}/donus')
        ->controller([SocialAuthController::class, 'callback'])
        ->requirements(['provider' => '[a-z0-9_-]{1,32}'])
        ->methods(['GET', 'POST']);

    $routes->add('liveux_social_auth_facebook_data_deletion', '/uyelik/sosyal/facebook/veri-silme')
        ->controller([SocialAuthController::class, 'facebookDataDeletion'])
        ->methods(['POST']);
};
