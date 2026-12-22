<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Tests\Unit;

use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\ProviderConfig;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;
use LiveUX\SocialAuthBundle\Provider\AppleProvider;
use LiveUX\SocialAuthBundle\Provider\FacebookProvider;
use LiveUX\SocialAuthBundle\Provider\GoogleProvider;
use LiveUX\SocialAuthBundle\Provider\LinkedInProvider;
use LiveUX\SocialAuthBundle\Provider\MicrosoftProvider;
use LiveUX\SocialAuthBundle\Service\PasswordlessService;
use LiveUX\SocialAuthBundle\Service\SocialAuthManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SocialAuthBundleTest extends TestCase
{
    public function testGoogleAuthorizationUrlIncludesPkceAndNonce(): void
    {
        $provider = new GoogleProvider(new MockHttpClient());
        $config = new ProviderConfig('google', true, 'google-client-id', 'google-secret');

        $url = $provider->buildAuthorizationUrl(
            config: $config,
            redirectUri: 'https://example.com/uyelik/sosyal/google/donus',
            state: 'state-123',
            codeChallenge: 'challenge-abc',
            nonce: 'nonce-xyz',
        );

        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);

        self::assertSame('accounts.google.com', $parts['host'] ?? null);
        self::assertSame('google-client-id', $query['client_id'] ?? null);
        self::assertSame('code', $query['response_type'] ?? null);
        self::assertSame('state-123', $query['state'] ?? null);
        self::assertSame('nonce-xyz', $query['nonce'] ?? null);
        self::assertSame('challenge-abc', $query['code_challenge'] ?? null);
        self::assertSame('S256', $query['code_challenge_method'] ?? null);
    }

    public function testLinkedInAuthorizationUrlIncludesOpenIdScopesAndNonce(): void
    {
        $provider = new LinkedInProvider(new MockHttpClient());
        $config = new ProviderConfig('linkedin', true, 'li-client-id', 'li-secret');

        $url = $provider->buildAuthorizationUrl(
            config: $config,
            redirectUri: 'https://example.com/uyelik/sosyal/linkedin/donus',
            state: 'state-li',
            nonce: 'nonce-li',
        );

        parse_str(parse_url($url, \PHP_URL_QUERY) ?: '', $query);

        self::assertSame('openid profile email', $query['scope'] ?? null);
        self::assertSame('state-li', $query['state'] ?? null);
        self::assertSame('nonce-li', $query['nonce'] ?? null);
    }

    public function testFacebookParseSignedRequestValidatesSignature(): void
    {
        $provider = new FacebookProvider(new MockHttpClient());
        $secret = 'fb-app-secret';
        $payloadJson = json_encode(['user_id' => '987654321', 'algorithm' => 'HMAC-SHA256'], \JSON_THROW_ON_ERROR);
        $encodedPayload = rtrim(strtr(base64_encode($payloadJson), '+/', '-_'), '=');
        $encodedSig = rtrim(strtr(base64_encode(hash_hmac('sha256', $encodedPayload, $secret, true)), '+/', '-_'), '=');

        $decoded = $provider->parseSignedRequest($encodedSig . '.' . $encodedPayload, $secret);
        self::assertSame('987654321', $decoded['user_id'] ?? null);

        $this->expectException(SocialAuthException::class);
        $provider->parseSignedRequest($encodedSig . '.' . $encodedPayload, 'wrong-secret');
    }

    public function testManagerRejectsInvalidStateAndConsumesSession(): void
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('https://example.com/uyelik/sosyal/google/donus');

        $manager = new SocialAuthManager(
            providers: [new GoogleProvider(new MockHttpClient())],
            providerConfigs: [
                'google' => [
                    'enabled' => true,
                    'client_id' => 'google-client-id',
                    'client_secret' => 'google-secret',
                ],
            ],
            urlGenerator: $urlGenerator,
        );

        $session = new Session(new MockArraySessionStorage());
        $startRequest = Request::create('/uyelik/sosyal/google/baslat');
        $startRequest->setSession($session);

        $authUrl = $manager->startAuthorization('google', $startRequest);
        self::assertStringContainsString('accounts.google.com', $authUrl);

        $badCallback = Request::create('/uyelik/sosyal/google/donus', 'GET', [
            'state' => 'tampered-state',
            'code' => 'some-code',
        ]);
        $badCallback->setSession($session);

        $this->expectException(SocialAuthException::class);
        $this->expectExceptionMessage('Invalid or expired OAuth state parameter.');
        $manager->handleCallback('google', $badCallback);
    }

    public function testSocialUserProfileRoundTrip(): void
    {
        $profile = new SocialUserProfile(
            provider: 'google',
            providerUserId: 'sub-1',
            email: 'uye@firma.com',
            emailVerified: true,
            firstName: 'Ali',
            lastName: 'Yilmaz',
            displayName: 'Ali Yilmaz',
            avatarUrl: 'https://example.com/avatar.png',
        );

        self::assertTrue($profile->hasVerifiedEmail());

        $restored = SocialUserProfile::fromArray($profile->toArray());
        self::assertSame('google', $restored->provider);
        self::assertSame('sub-1', $restored->providerUserId);
        self::assertSame('uye@firma.com', $restored->email);
        self::assertTrue($restored->hasVerifiedEmail());
    }

    public function testMicrosoftAuthorizationUrlIncludesPkceAndNonce(): void
    {
        $provider = new MicrosoftProvider(new MockHttpClient());
        $config = new ProviderConfig('microsoft', true, 'ms-client-id', 'ms-secret');

        $url = $provider->buildAuthorizationUrl(
            config: $config,
            redirectUri: 'https://example.com/uyelik/sosyal/microsoft/donus',
            state: 'state-ms',
            codeChallenge: 'challenge-ms',
            nonce: 'nonce-ms',
        );

        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);

        self::assertSame('login.microsoftonline.com', $parts['host'] ?? null);
        self::assertSame('ms-client-id', $query['client_id'] ?? null);
        self::assertSame('S256', $query['code_challenge_method'] ?? null);
        self::assertSame('nonce-ms', $query['nonce'] ?? null);
    }

    public function testAppleAuthorizationUrlIncludesScopesAndNonce(): void
    {
        $provider = new AppleProvider(new MockHttpClient());
        $config = new ProviderConfig('apple', true, 'com.example.web', 'apple-jwt-secret');

        $url = $provider->buildAuthorizationUrl(
            config: $config,
            redirectUri: 'https://example.com/uyelik/sosyal/apple/donus',
            state: 'state-apple',
            nonce: 'nonce-apple',
        );

        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);

        self::assertSame('appleid.apple.com', $parts['host'] ?? null);
        self::assertSame('name email', $query['scope'] ?? null);
        self::assertSame('nonce-apple', $query['nonce'] ?? null);
    }

    public function testPasswordlessOtpAndMagicTokenAreSingleUseAndAttemptLimited(): void
    {
        $service = new PasswordlessService(new ArrayAdapter(), ttlSeconds: 300, maxAttempts: 2);
        $challenge = $service->createChallenge('sms', ' 05551234567 ');

        self::assertSame('sms', $challenge->channel);
        self::assertSame('05551234567', $challenge->identifier);
        self::assertMatchesRegularExpression('/^\d{6}$/', $challenge->otpCode);

        // Wrong attempt consumes one try; correct OTP succeeds and deletes entry
        self::assertFalse($service->verifyOtp('sms', '05551234567', '000000'));
        self::assertTrue($service->verifyOtp('sms', '05551234567', $challenge->otpCode));
        self::assertFalse($service->verifyOtp('sms', '05551234567', $challenge->otpCode));

        // Magic token can only be consumed once
        $consumed = $service->consumeMagicToken($challenge->magicToken);
        self::assertSame(['channel' => 'sms', 'identifier' => '05551234567'], $consumed);
        self::assertNull($service->consumeMagicToken($challenge->magicToken));
    }
}
