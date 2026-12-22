<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Model;

final readonly class ProviderConfig
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(
        public string $name,
        public bool $enabled,
        public string $clientId,
        public string $clientSecret,
        public array $scopes = [],
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->enabled && $this->clientId !== '' && $this->clientSecret !== '';
    }
}
