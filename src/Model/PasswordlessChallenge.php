<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Model;

final readonly class PasswordlessChallenge
{
    public function __construct(
        public string $channel,
        public string $identifier,
        public string $otpCode,
        public string $magicToken,
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
