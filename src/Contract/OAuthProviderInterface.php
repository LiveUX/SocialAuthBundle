<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Contract;

use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;

interface OAuthProviderInterface
{
    public function getName(): string;

    public function getLabel(): string;

    public function supportsPkce(): bool;

    public function supportsNonce(): bool;

    public function buildAuthorizationUrl(
        ProviderConfig $config,
        string $redirectUri,
        string $state,
        ?string $codeChallenge = null,
        ?string $nonce = null,
    ): string;

    public function fetchUserProfile(
        ProviderConfig $config,
        string $code,
        string $redirectUri,
        ?string $codeVerifier = null,
        ?string $expectedNonce = null,
    ): SocialUserProfile;
}
