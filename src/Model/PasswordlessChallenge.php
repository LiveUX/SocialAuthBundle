<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Model;

final readonly class PasswordlessChallenge
{
    public function __construct(
        public string $channel,
        public string $identifier,
        #[\SensitiveParameter]
        public string $otpCode,
        #[\SensitiveParameter]
        public string $magicToken,
        public \DateTimeImmutable $expiresAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'channel' => $this->channel,
            'identifier' => $this->identifier,
            'otpCode' => '***REDACTED***',
            'magicToken' => '***REDACTED***',
            'expiresAt' => $this->expiresAt,
        ];
    }
}
