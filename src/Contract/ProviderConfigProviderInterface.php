<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Contract;

use LiveUX\SocialAuthBundle\Model\ProviderConfig;

/**
 * Optional dynamic configuration provider so host applications can store
 * OAuth credentials (encrypted) in their database / admin panel instead of .env.
 */
interface ProviderConfigProviderInterface
{
    public function getProviderConfig(string $providerName): ?ProviderConfig;
}
