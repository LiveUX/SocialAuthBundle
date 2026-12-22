<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Service;

use LiveUX\SocialAuthBundle\Model\PasswordlessChallenge;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Generates and verifies short-lived 6-digit OTP codes and magic-link tokens
 * for passwordless email or SMS login. Only SHA-256 hashes are stored in cache.
 */
final class PasswordlessService
{
    private const string OTP_PREFIX = 'liveux_pwless_otp_';
    private const string TOKEN_PREFIX = 'liveux_pwless_tok_';

    public function __construct(
        private readonly CacheItemPoolInterface $cachePool,
        private readonly int $ttlSeconds = 300,
        private readonly int $maxAttempts = 5,
    ) {
    }

    public function createChallenge(string $channel, string $identifier): PasswordlessChallenge
    {
        $normalizedChannel = mb_strtolower(trim($channel), 'UTF-8');
        $normalizedIdentifier = self::normalizeIdentifier($identifier);
        $otpCode = str_pad((string) random_int(100000, 999999), 6, '0', \STR_PAD_LEFT);
        $magicToken = bin2hex(random_bytes(32));
        $expiresAt = new \DateTimeImmutable(sprintf('+%d seconds', $this->ttlSeconds));

        $otpKey = self::otpCacheKey($normalizedChannel, $normalizedIdentifier);
        $otpItem = $this->cachePool->getItem($otpKey);
        $otpItem->set([
            'code_hash' => hash('sha256', $otpCode),
            'attempts' => 0,
            'expires_at' => $expiresAt->getTimestamp(),
        ]);
        $otpItem->expiresAfter($this->ttlSeconds);
        $this->cachePool->save($otpItem);

        $tokenKey = self::tokenCacheKey($magicToken);
        $tokenItem = $this->cachePool->getItem($tokenKey);
        $tokenItem->set([
            'channel' => $normalizedChannel,
            'identifier' => $normalizedIdentifier,
            'expires_at' => $expiresAt->getTimestamp(),
        ]);
        $tokenItem->expiresAfter($this->ttlSeconds);
        $this->cachePool->save($tokenItem);

        return new PasswordlessChallenge(
            channel: $normalizedChannel,
            identifier: $normalizedIdentifier,
            otpCode: $otpCode,
            magicToken: $magicToken,
            expiresAt: $expiresAt,
        );
    }

    public function verifyOtp(string $channel, string $identifier, string $code): bool
    {
        $normalizedChannel = mb_strtolower(trim($channel), 'UTF-8');
        $normalizedIdentifier = self::normalizeIdentifier($identifier);
        $trimmedCode = trim($code);
        if ($trimmedCode === '') {
            return false;
        }

        $key = self::otpCacheKey($normalizedChannel, $normalizedIdentifier);
        $item = $this->cachePool->getItem($key);
        if (!$item->isHit()) {
            return false;
        }

        $data = $item->get();
        if (!is_array($data)) {
            $this->cachePool->deleteItem($key);

            return false;
        }

        $expiresAt = is_int($data['expires_at'] ?? null) ? $data['expires_at'] : 0;
        if ($expiresAt <= time()) {
            $this->cachePool->deleteItem($key);

            return false;
        }

        $attempts = is_int($data['attempts'] ?? null) ? $data['attempts'] : 0;
        if ($attempts >= $this->maxAttempts) {
            $this->cachePool->deleteItem($key);

            return false;
        }

        $expectedHash = is_string($data['code_hash'] ?? null) ? $data['code_hash'] : '';
        if ($expectedHash !== '' && hash_equals($expectedHash, hash('sha256', $trimmedCode))) {
            $this->cachePool->deleteItem($key);

            return true;
        }

        $data['attempts'] = $attempts + 1;
        if ($data['attempts'] >= $this->maxAttempts) {
            $this->cachePool->deleteItem($key);
        } else {
            $item->set($data);
            $item->expiresAfter(max(1, $expiresAt - time()));
            $this->cachePool->save($item);
        }

        return false;
    }

    /**
     * Verifies and consumes a single-use magic-link token.
     *
     * @return array{channel: string, identifier: string}|null
     */
    public function consumeMagicToken(string $token): ?array
    {
        $trimmed = trim($token);
        if ($trimmed === '') {
            return null;
        }

        $key = self::tokenCacheKey($trimmed);
        $item = $this->cachePool->getItem($key);
        if (!$item->isHit()) {
            return null;
        }

        $data = $item->get();
        $this->cachePool->deleteItem($key);

        if (!is_array($data)) {
            return null;
        }

        $expiresAt = is_int($data['expires_at'] ?? null) ? $data['expires_at'] : 0;
        if ($expiresAt <= time()) {
            return null;
        }

        $channel = is_string($data['channel'] ?? null) ? $data['channel'] : '';
        $identifier = is_string($data['identifier'] ?? null) ? $data['identifier'] : '';
        if ($channel === '' || $identifier === '') {
            return null;
        }

        return [
            'channel' => $channel,
            'identifier' => $identifier,
        ];
    }

    private static function normalizeIdentifier(string $identifier): string
    {
        return mb_strtolower(trim($identifier), 'UTF-8');
    }

    private static function otpCacheKey(string $channel, string $identifier): string
    {
        return self::OTP_PREFIX . hash('sha256', $channel . '|' . $identifier);
    }

    private static function tokenCacheKey(string $token): string
    {
        return self::TOKEN_PREFIX . hash('sha256', $token);
    }
}
