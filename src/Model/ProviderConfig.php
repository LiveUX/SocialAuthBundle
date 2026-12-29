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
        #[\SensitiveParameter]
        public string $clientSecret,
        public array $scopes = [],
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->enabled && $this->clientId !== '' && $this->clientSecret !== '';
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'name' => $this->name,
            'enabled' => $this->enabled,
            'clientId' => $this->clientId,
            'clientSecret' => $this->clientSecret !== '' ? '***REDACTED***' : '',
            'scopes' => $this->scopes,
        ];
    }
}
