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
    private const string GENERATION_PREFIX = 'liveux_pwless_gen_';
    private const string DUMMY_OTP_HASH = '0000000000000000000000000000000000000000000000000000000000000000';
    private const int MAX_CHANNEL_LENGTH = 32;
    private const int MAX_IDENTIFIER_LENGTH = 254;
    private const int MAX_OTP_LENGTH = 16;

    public function __construct(
        private readonly CacheItemPoolInterface $cachePool,
        private readonly int $ttlSeconds = 300,
        private readonly int $maxAttempts = 5,
    ) {
        if ($this->ttlSeconds <= 0) {
            throw new \InvalidArgumentException('Passwordless TTL must be a positive integer.');
        }
        if ($this->maxAttempts <= 0) {
            throw new \InvalidArgumentException('Passwordless max attempts must be a positive integer.');
        }
    }

    public function createChallenge(string $channel, string $identifier): PasswordlessChallenge
    {
        $normalizedChannel = self::normalizeAndValidateChannel($channel);
        $normalizedIdentifier = self::normalizeAndValidateIdentifier($identifier);
        $otpCode = str_pad((string) random_int(100000, 999999), 6, '0', \STR_PAD_LEFT);
        $magicToken = bin2hex(random_bytes(32));
        $challengeId = bin2hex(random_bytes(16));
        $expiresAt = new \DateTimeImmutable(sprintf('+%d seconds', $this->ttlSeconds));

        $targetHash = self::targetHash($normalizedChannel, $normalizedIdentifier);
        $otpKey = self::OTP_PREFIX . $targetHash;
        $tokenKey = self::tokenCacheKey($magicToken);

        $otpItem = $this->cachePool->getItem($otpKey);
        $otpItem->set([
            'challenge_id' => $challengeId,
            'token_key' => $tokenKey,
            'code_hash' => hash('sha256', $otpCode),
            'attempts' => 0,
            'expires_at' => $expiresAt->getTimestamp(),
        ]);
        $otpItem->expiresAfter($this->ttlSeconds);
        if (!$this->cachePool->save($otpItem)) {
            throw new \RuntimeException('Unable to persist the passwordless OTP challenge.');
        }

        $tokenItem = $this->cachePool->getItem($tokenKey);
        $tokenItem->set([
            'challenge_id' => $challengeId,
            'channel' => $normalizedChannel,
            'identifier' => $normalizedIdentifier,
            'expires_at' => $expiresAt->getTimestamp(),
        ]);
        $tokenItem->expiresAfter($this->ttlSeconds);
        if (!$this->cachePool->save($tokenItem)) {
            $this->deleteOwnOtpItem($otpKey, $challengeId);
            throw new \RuntimeException('Unable to persist the passwordless magic-link challenge.');
        }

        // Rotate the active generation marker so previously issued magic links for the same target become invalid.
        $generationItem = $this->cachePool->getItem(self::GENERATION_PREFIX . $targetHash);
        $generationItem->set($challengeId);
        $generationItem->expiresAfter($this->ttlSeconds);
        if (!$this->cachePool->save($generationItem)) {
            $this->cachePool->deleteItem($tokenKey);
            $this->deleteOwnOtpItem($otpKey, $challengeId);
            throw new \RuntimeException('Unable to persist the passwordless challenge generation marker.');
        }

        return new PasswordlessChallenge(
            channel: $normalizedChannel,
            identifier: $normalizedIdentifier,
            otpCode: $otpCode,
            magicToken: $magicToken,
            expiresAt: $expiresAt,
        );
    }

    public function verifyOtp(string $channel, string $identifier, #[\SensitiveParameter] string $code): bool
    {
        try {
            $normalizedChannel = self::normalizeAndValidateChannel($channel);
            $normalizedIdentifier = self::normalizeAndValidateIdentifier($identifier);
        } catch (\InvalidArgumentException) {
            return false;
        }
        $trimmedCode = trim($code);
        if ($trimmedCode === '' || strlen($trimmedCode) > self::MAX_OTP_LENGTH) {
            return false;
        }

        $targetHash = self::targetHash($normalizedChannel, $normalizedIdentifier);
        $key = self::OTP_PREFIX . $targetHash;
        $item = $this->cachePool->getItem($key);
        if (!$item->isHit()) {
            hash_equals(self::DUMMY_OTP_HASH, hash('sha256', $trimmedCode));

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
            $companionTokenKey = is_string($data['token_key'] ?? null) ? $data['token_key'] : '';
            if ($companionTokenKey !== '') {
                $this->cachePool->deleteItem($companionTokenKey);
            }
            $challengeId = is_string($data['challenge_id'] ?? null) ? $data['challenge_id'] : '';
            $this->deleteOwnGenerationItem(self::GENERATION_PREFIX . $targetHash, $challengeId);

            return true;
        }

        $data['attempts'] = $attempts + 1;
        if ($data['attempts'] >= $this->maxAttempts) {
            $this->cachePool->deleteItem($key);
        } else {
            $item->set($data);
            $item->expiresAfter(max(1, $expiresAt - time()));
            if (!$this->cachePool->save($item)) {
                // Fail closed so a transient cache write failure cannot allow unlimited OTP guesses.
                $this->cachePool->deleteItem($key);
            }
        }

        return false;
    }

    /**
     * Verifies and consumes a single-use magic-link token.
     *
     * @return array{channel: string, identifier: string}|null
     */
    public function consumeMagicToken(#[\SensitiveParameter] string $token): ?array
    {
        $trimmed = strtolower(trim($token));
        if (strlen($trimmed) !== 64 || !ctype_xdigit($trimmed)) {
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

        $targetHash = self::targetHash($channel, $identifier);
        $generationKey = self::GENERATION_PREFIX . $targetHash;
        $otpKey = self::OTP_PREFIX . $targetHash;

        $challengeId = is_string($data['challenge_id'] ?? null) ? $data['challenge_id'] : '';
        if ($challengeId !== '') {
            $generationItem = $this->cachePool->getItem($generationKey);
            if (!$generationItem->isHit()) {
                return null;
            }
            $activeId = $generationItem->get();
            if (!is_string($activeId) || !hash_equals($activeId, $challengeId)) {
                return null;
            }

            $this->cachePool->deleteItem($generationKey);
            $this->deleteOwnOtpItem($otpKey, $challengeId);
        } else {
            $this->cachePool->deleteItem($generationKey);
            $this->cachePool->deleteItem($otpKey);
        }

        return [
            'channel' => $channel,
            'identifier' => $identifier,
        ];
    }

    private function deleteOwnOtpItem(string $otpKey, string $challengeId): void
    {
        $currentItem = $this->cachePool->getItem($otpKey);
        $currentData = $currentItem->isHit() ? $currentItem->get() : null;
        if (is_array($currentData) && is_string($currentData['challenge_id'] ?? null) && hash_equals($challengeId, $currentData['challenge_id'])) {
            $this->cachePool->deleteItem($otpKey);
        }
    }

    private function deleteOwnGenerationItem(string $generationKey, string $challengeId): void
    {
        if ($challengeId === '') {
            $this->cachePool->deleteItem($generationKey);

            return;
        }

        $currentItem = $this->cachePool->getItem($generationKey);
        $activeId = $currentItem->isHit() ? $currentItem->get() : null;
        if (is_string($activeId) && hash_equals($challengeId, $activeId)) {
            $this->cachePool->deleteItem($generationKey);
        }
    }

    private static function normalizeAndValidateChannel(string $channel): string
    {
        $normalized = mb_strtolower(trim($channel), 'UTF-8');
        if ($normalized === '' || strlen($normalized) > self::MAX_CHANNEL_LENGTH || preg_match('/[\x00-\x1F\x7F]/', $normalized) === 1) {
            throw new \InvalidArgumentException('Passwordless channel must be a non-empty string up to 32 bytes without control characters.');
        }

        return $normalized;
    }

    private static function normalizeAndValidateIdentifier(string $identifier): string
    {
        $normalized = mb_strtolower(trim($identifier), 'UTF-8');
        if ($normalized === '' || strlen($normalized) > self::MAX_IDENTIFIER_LENGTH || preg_match('/[\x00-\x1F\x7F]/', $normalized) === 1) {
            throw new \InvalidArgumentException('Passwordless identifier must be a non-empty string up to 254 bytes without control characters.');
        }

        return $normalized;
    }

    private static function targetHash(string $channel, string $identifier): string
    {
        $encoded = json_encode([$channel, $identifier], \JSON_THROW_ON_ERROR);

        return hash('sha256', $encoded);
    }

    private static function tokenCacheKey(string $token): string
    {
        return self::TOKEN_PREFIX . hash('sha256', $token);
    }
}
