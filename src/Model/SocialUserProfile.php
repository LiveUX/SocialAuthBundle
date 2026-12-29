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
     * Prevents full provider `rawClaims` payloads from leaking into exception dumps or profiler logs.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'provider' => $this->provider,
            'providerUserId' => $this->providerUserId,
            'email' => $this->email,
            'emailVerified' => $this->emailVerified,
            'firstName' => $this->firstName,
            'lastName' => $this->lastName,
            'displayName' => $this->displayName,
            'avatarUrl' => $this->avatarUrl,
            'rawClaims' => sprintf('[%d claims redacted]', count($this->rawClaims)),
        ];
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
        $provider = $data['provider'] ?? null;
        if (!is_string($provider)) {
            throw new \InvalidArgumentException('SocialUserProfile requires a valid non-empty string "provider".');
        }
        $cleanProvider = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $provider));
        if ($cleanProvider === '' || strlen($cleanProvider) > 64) {
            throw new \InvalidArgumentException('SocialUserProfile requires a valid non-empty string "provider".');
        }

        $providerUserId = $data['provider_user_id'] ?? null;
        if (!is_string($providerUserId)) {
            throw new \InvalidArgumentException('SocialUserProfile requires a valid non-empty string "provider_user_id".');
        }
        $cleanUserId = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $providerUserId));
        if ($cleanUserId === '' || strlen($cleanUserId) > 255) {
            throw new \InvalidArgumentException('SocialUserProfile requires a valid non-empty string "provider_user_id".');
        }

        $email = self::sanitizeEmail($data['email'] ?? null);

        return new self(
            provider: $cleanProvider,
            providerUserId: $cleanUserId,
            email: $email,
            emailVerified: $email !== null && (($data['email_verified'] ?? false) === true),
            firstName: self::boundedNullableString($data['first_name'] ?? null, 128),
            lastName: self::boundedNullableString($data['last_name'] ?? null, 128),
            displayName: self::boundedNullableString($data['display_name'] ?? null, 255),
            avatarUrl: self::sanitizeHttpsUrl($data['avatar_url'] ?? null),
        );
    }

    public static function sanitizeEmail(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $value));
        if ($cleaned === '' || strlen($cleaned) > 254 || preg_match('/\s/', $cleaned) === 1) {
            return null;
        }

        $lower = mb_strtolower($cleaned, 'UTF-8');
        $atPos = strpos($lower, '@');
        if ($atPos === false || $atPos === 0 || strpos($lower, '@', $atPos + 1) !== false) {
            return null;
        }

        $domain = substr($lower, $atPos + 1);
        if ($domain === '' || !str_contains($domain, '.') || str_starts_with($domain, '.') || str_ends_with($domain, '.')) {
            return null;
        }

        return $lower;
    }

    public static function sanitizeHttpsUrl(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || strlen($trimmed) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return null;
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return null;
        }

        $scheme = $parts['scheme'] ?? null;
        if (!is_string($scheme) || strtolower($scheme) !== 'https') {
            return null;
        }

        $host = $parts['host'] ?? null;
        if (!is_string($host) || $host === '') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $lowerHost = strtolower(trim($host, '[]'));
        if ($lowerHost === '' || $lowerHost === 'localhost' || str_ends_with($lowerHost, '.localhost') || str_ends_with($lowerHost, '.local')) {
            return null;
        }

        if (filter_var($lowerHost, \FILTER_VALIDATE_IP) !== false) {
            if (filter_var($lowerHost, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
        }

        return $trimmed;
    }

    private static function boundedNullableString(mixed $value, int $maxLength): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $value));
        if ($cleaned === '') {
            return null;
        }

        return mb_substr($cleaned, 0, $maxLength, 'UTF-8');
    }
}
