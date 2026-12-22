<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Model;

final readonly class SocialUserProfile
{
    /**
     * @param array<string, mixed> $rawClaims
     */
    public function __construct(
        public string $provider,
        public string $providerUserId,
        public ?string $email,
        public bool $emailVerified,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $displayName,
        public ?string $avatarUrl,
        public array $rawClaims = [],
    ) {
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email !== null && $this->email !== '' && $this->emailVerified;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'provider_user_id' => $this->providerUserId,
            'email' => $this->email,
            'email_verified' => $this->emailVerified,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'display_name' => $this->displayName,
            'avatar_url' => $this->avatarUrl,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            provider: (string) ($data['provider'] ?? ''),
            providerUserId: (string) ($data['provider_user_id'] ?? ''),
            email: isset($data['email']) && is_string($data['email']) && $data['email'] !== '' ? $data['email'] : null,
            emailVerified: (bool) ($data['email_verified'] ?? false),
            firstName: isset($data['first_name']) && is_string($data['first_name']) && $data['first_name'] !== '' ? $data['first_name'] : null,
            lastName: isset($data['last_name']) && is_string($data['last_name']) && $data['last_name'] !== '' ? $data['last_name'] : null,
            displayName: isset($data['display_name']) && is_string($data['display_name']) && $data['display_name'] !== '' ? $data['display_name'] : null,
            avatarUrl: isset($data['avatar_url']) && is_string($data['avatar_url']) && $data['avatar_url'] !== '' ? $data['avatar_url'] : null,
        );
    }
}
