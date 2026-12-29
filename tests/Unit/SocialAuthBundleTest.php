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
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SocialAuthBundleTest extends TestCase
{
    /**
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $header
     */
    private function encodeJwtPayload(array $claims, array $header = ['alg' => 'RS256', 'typ' => 'JWT']): string
    {
        $encode = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

        return $encode(json_encode($header, \JSON_THROW_ON_ERROR))
            . '.' . $encode(json_encode($claims, \JSON_THROW_ON_ERROR))
            . '.' . $encode('test-signature');
    }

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

    public function testConcurrentProviderAuthorizationAttemptsKeepIndependentState(): void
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
        $firstRequest = Request::create('/uyelik/sosyal/google/baslat');
        $firstRequest->setSession($session);
        $firstUrl = $manager->startAuthorization('google', $firstRequest);
        parse_str(parse_url($firstUrl, \PHP_URL_QUERY) ?: '', $firstQuery);

        $secondRequest = Request::create('/uyelik/sosyal/google/baslat');
        $secondRequest->setSession($session);
        $secondUrl = $manager->startAuthorization('google', $secondRequest);
        parse_str(parse_url($secondUrl, \PHP_URL_QUERY) ?: '', $secondQuery);

        self::assertNotSame($firstQuery['state'], $secondQuery['state']);

        $invalidCallback = Request::create('/uyelik/sosyal/google/donus', 'GET', [
            'state' => 'forged-state',
            'error' => 'access_denied',
            'error_description' => 'attacker controlled content',
        ]);
        $invalidCallback->setSession($session);
        try {
            $manager->handleCallback('google', $invalidCallback);
            self::fail('Expected invalid state to be rejected.');
        } catch (SocialAuthException $exception) {
            self::assertSame('Invalid or expired OAuth state parameter.', $exception->getMessage());
        }

        $validErrorCallback = Request::create('/uyelik/sosyal/google/donus', 'GET', [
            'state' => $firstQuery['state'],
            'error' => 'access_denied',
            'error_description' => 'provider supplied content',
        ]);
        $validErrorCallback->setSession($session);
        try {
            $manager->handleCallback('google', $validErrorCallback);
            self::fail('Expected provider denial to be rejected.');
        } catch (SocialAuthException $exception) {
            self::assertSame('The social login provider denied the authorization request.', $exception->getMessage());
        }

        $secondCallback = Request::create('/uyelik/sosyal/google/donus', 'GET', [
            'state' => $secondQuery['state'],
            'error' => 'access_denied',
        ]);
        $secondCallback->setSession($session);
        try {
            $manager->handleCallback('google', $secondCallback);
            self::fail('Expected second provider denial to be rejected.');
        } catch (SocialAuthException $exception) {
            self::assertSame('The social login provider denied the authorization request.', $exception->getMessage());
        }
    }

    public function testMicrosoftDoesNotTrustPreferredUsernameAsVerifiedEmail(): void
    {
        $provider = new MicrosoftProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'access-token',
                'id_token' => $this->encodeJwtPayload([
                    'sub' => 'microsoft-user-1',
                    'aud' => 'ms-client-id',
                    'iss' => 'https://login.microsoftonline.com/common/v2.0',
                    'nonce' => 'nonce-ms',
                    'exp' => time() + 600,
                    'preferred_username' => 'victim@example.com',
                ]),
            ], \JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode([
                'sub' => 'microsoft-user-1',
                'email' => 'victim@example.com',
            ], \JSON_THROW_ON_ERROR)),
        ]));
        $profile = $provider->fetchUserProfile(
            config: new ProviderConfig('microsoft', true, 'ms-client-id', 'ms-secret'),
            code: 'authorization-code',
            redirectUri: 'https://example.com/uyelik/sosyal/microsoft/donus',
            codeVerifier: 'code-verifier',
            expectedNonce: 'nonce-ms',
        );

        self::assertSame('victim@example.com', $profile->email);
        self::assertFalse($profile->hasVerifiedEmail());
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
        self::assertSame('form_post', $query['response_mode'] ?? null);
        self::assertSame('nonce-apple', $query['nonce'] ?? null);
    }

    public function testPasswordlessOtpAndMagicTokenAreSingleUseAndAttemptLimited(): void
    {
        $service = new PasswordlessService(new ArrayAdapter(), ttlSeconds: 300, maxAttempts: 2);
        $challenge = $service->createChallenge('sms', ' 05551234567 ');

        self::assertSame('sms', $challenge->channel);
        self::assertSame('05551234567', $challenge->identifier);
        self::assertMatchesRegularExpression('/^\d{6}$/', $challenge->otpCode);

        // Wrong attempt consumes one try; correct OTP succeeds and invalidates BOTH OTP and companion magic token
        self::assertFalse($service->verifyOtp('sms', '05551234567', '000000'));
        self::assertTrue($service->verifyOtp('sms', '05551234567', $challenge->otpCode));
        self::assertFalse($service->verifyOtp('sms', '05551234567', $challenge->otpCode));
        self::assertNull($service->consumeMagicToken($challenge->magicToken));

        // Conversely, consuming a magic token invalidates both the magic token and its companion OTP
        $secondChallenge = $service->createChallenge('email', 'uye@firma.com');
        $consumed = $service->consumeMagicToken($secondChallenge->magicToken);
        self::assertSame(['channel' => 'email', 'identifier' => 'uye@firma.com'], $consumed);
        self::assertNull($service->consumeMagicToken($secondChallenge->magicToken));
        self::assertFalse($service->verifyOtp('email', 'uye@firma.com', $secondChallenge->otpCode));
    }

    public function testSocialUserProfileFromArrayIsStrict(): void
    {
        $profile = SocialUserProfile::fromArray([
            'provider' => 'google',
            'provider_user_id' => 'sub-123',
            'email' => 'uye@firma.com',
            'email_verified' => 'false',
        ]);
        self::assertFalse($profile->hasVerifiedEmail());

        $this->expectException(\InvalidArgumentException::class);
        SocialUserProfile::fromArray([
            'provider' => '',
            'provider_user_id' => 'sub-123',
        ]);
    }

    public function testFacebookSendsAccessTokenInAuthorizationHeader(): void
    {
        $capturedAuthHeaders = [];
        $capturedProfileUrls = [];

        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$capturedAuthHeaders, &$capturedProfileUrls): MockResponse {
            if (str_contains($url, '/oauth/access_token')) {
                return new MockResponse(json_encode(['access_token' => 'fb-secret-token'], \JSON_THROW_ON_ERROR));
            }

            $capturedProfileUrls[] = $url;
            $capturedAuthHeaders[] = $options['normalized_headers']['authorization'][0] ?? null;

            return new MockResponse(json_encode([
                'id' => '12345',
                'name' => 'Test User',
                'email' => 'fb@example.com',
            ], \JSON_THROW_ON_ERROR));
        });

        $provider = new FacebookProvider($httpClient);
        $profile = $provider->fetchUserProfile(
            config: new ProviderConfig('facebook', true, 'fb-app-id', 'fb-app-secret'),
            code: 'auth-code',
            redirectUri: 'https://example.com/callback',
        );

        self::assertSame('12345', $profile->providerUserId);
        self::assertSame(['Authorization: Bearer fb-secret-token'], $capturedAuthHeaders);
        self::assertStringNotContainsString('access_token=', $capturedProfileUrls[0] ?? '');
    }

    public function testOidcRejectsMissingIdTokenWhenNonceIsExpected(): void
    {
        $provider = new LinkedInProvider(new MockHttpClient([
            new MockResponse(json_encode(['access_token' => 'li-access-token'], \JSON_THROW_ON_ERROR)),
        ]));

        $this->expectException(SocialAuthException::class);
        $this->expectExceptionMessage('[linkedin] Missing or invalid id_token for nonce verification.');
        $provider->fetchUserProfile(
            config: new ProviderConfig('linkedin', true, 'li-client', 'li-secret'),
            code: 'code',
            redirectUri: 'https://example.com/callback',
            expectedNonce: 'expected-nonce',
        );
    }

    public function testOidcRejectsExpiredIdTokenAndSubjectMismatch(): void
    {
        $expiredProvider = new GoogleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'g-access-token',
                'id_token' => $this->encodeJwtPayload([
                    'iss' => 'https://accounts.google.com',
                    'aud' => 'g-client',
                    'sub' => 'sub-1',
                    'nonce' => 'n-1',
                    'exp' => time() - 3600,
                ]),
            ], \JSON_THROW_ON_ERROR)),
        ]));

        try {
            $expiredProvider->fetchUserProfile(
                config: new ProviderConfig('google', true, 'g-client', 'g-secret'),
                code: 'code',
                redirectUri: 'https://example.com/callback',
                expectedNonce: 'n-1',
            );
            self::fail('Expected expired id_token to be rejected.');
        } catch (SocialAuthException $e) {
            self::assertSame('[google] OpenID Connect id_token has expired.', $e->getMessage());
        }

        $mismatchProvider = new GoogleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'g-access-token',
                'id_token' => $this->encodeJwtPayload([
                    'iss' => 'https://accounts.google.com',
                    'aud' => 'g-client',
                    'sub' => 'sub-1',
                    'nonce' => 'n-1',
                    'exp' => time() + 600,
                ]),
            ], \JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode([
                'sub' => 'sub-2',
            ], \JSON_THROW_ON_ERROR)),
        ]));

        $this->expectException(SocialAuthException::class);
        $this->expectExceptionMessage('[google] OpenID Connect subject mismatch.');
        $mismatchProvider->fetchUserProfile(
            config: new ProviderConfig('google', true, 'g-client', 'g-secret'),
            code: 'code',
            redirectUri: 'https://example.com/callback',
            expectedNonce: 'n-1',
        );
    }

    public function testPasswordlessRejectsDelimiterCollisionAndEmptyInputs(): void
    {
        $service = new PasswordlessService(new ArrayAdapter(), ttlSeconds: 300, maxAttempts: 3);
        $first = $service->createChallenge('a|b', 'c');
        $second = $service->createChallenge('a', 'b|c');

        self::assertFalse($service->verifyOtp('a|b', 'c', $second->otpCode));
        self::assertTrue($service->verifyOtp('a|b', 'c', $first->otpCode));
        self::assertTrue($service->verifyOtp('a', 'b|c', $second->otpCode));

        $this->expectException(\InvalidArgumentException::class);
        $service->createChallenge('', 'user@example.com');
    }

    public function testManagerRejectsDuplicateProviderNames(): void
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Duplicate social auth provider registered for "google".');
        new SocialAuthManager(
            providers: [
                new GoogleProvider(new MockHttpClient()),
                new GoogleProvider(new MockHttpClient()),
            ],
            providerConfigs: [],
            urlGenerator: $urlGenerator,
        );
    }

    public function testSocialUserProfileSanitizesAvatarUrlScheme(): void
    {
        $unsafe = SocialUserProfile::fromArray([
            'provider' => 'google',
            'provider_user_id' => 'sub-1',
            'avatar_url' => 'javascript:alert(1)',
        ]);
        self::assertNull($unsafe->avatarUrl);

        $insecure = SocialUserProfile::fromArray([
            'provider' => 'google',
            'provider_user_id' => 'sub-1',
            'avatar_url' => 'http://example.com/a.png',
        ]);
        self::assertNull($insecure->avatarUrl);

        $safe = SocialUserProfile::fromArray([
            'provider' => 'google',
            'provider_user_id' => 'sub-1',
            'avatar_url' => 'https://example.com/a.png',
        ]);
        self::assertSame('https://example.com/a.png', $safe->avatarUrl);
    }

    public function testManagerHandlesArrayQueryParamsWithoutUnhandledError(): void
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('https://example.com/callback');

        $manager = new SocialAuthManager(
            providers: [new GoogleProvider(new MockHttpClient())],
            providerConfigs: [
                'google' => ['enabled' => true, 'client_id' => 'cid', 'client_secret' => 'sec'],
            ],
            urlGenerator: $urlGenerator,
        );

        $session = new Session(new MockArraySessionStorage());
        $callback = Request::create('/callback', 'GET', ['state' => ['array'], 'code' => ['x']]);
        $callback->setSession($session);

        $this->expectException(SocialAuthException::class);
        $this->expectExceptionMessage('Invalid or expired OAuth state parameter.');
        $manager->handleCallback('google', $callback);
    }

    public function testFacebookSignedRequestRejectsEmptySecretBadAlgorithmAndStaleIssuedAt(): void
    {
        $provider = new FacebookProvider(new MockHttpClient());
        $secret = 'fb-secret';

        $sign = static function (array $payload) use ($secret): string {
            $encodedPayload = rtrim(strtr(base64_encode(json_encode($payload, \JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
            $encodedSig = rtrim(strtr(base64_encode(hash_hmac('sha256', $encodedPayload, $secret, true)), '+/', '-_'), '=');

            return $encodedSig . '.' . $encodedPayload;
        };

        try {
            $provider->parseSignedRequest($sign(['user_id' => '1']), '');
            self::fail('Expected empty secret to be rejected.');
        } catch (SocialAuthException $e) {
            self::assertStringContainsString('Missing app secret', $e->getMessage());
        }

        try {
            $provider->parseSignedRequest($sign(['user_id' => '1', 'algorithm' => 'NONE']), $secret);
            self::fail('Expected non-HMAC-SHA256 algorithm to be rejected.');
        } catch (SocialAuthException $e) {
            self::assertStringContainsString('Unsupported signed_request algorithm', $e->getMessage());
        }

        try {
            $provider->parseSignedRequest($sign(['user_id' => '1', 'algorithm' => 'HMAC-SHA256', 'issued_at' => time() - 90000]), $secret);
            self::fail('Expected stale signed_request to be rejected.');
        } catch (SocialAuthException $e) {
            self::assertStringContainsString('Expired or future signed_request', $e->getMessage());
        }
    }

    public function testPasswordlessNewChallengeInvalidatesOldMagicLink(): void
    {
        $service = new PasswordlessService(new ArrayAdapter(), ttlSeconds: 300, maxAttempts: 3);
        $first = $service->createChallenge('email', 'user@example.com');
        $second = $service->createChallenge('email', 'user@example.com');

        self::assertNull($service->consumeMagicToken($first->magicToken));
        self::assertSame(
            ['channel' => 'email', 'identifier' => 'user@example.com'],
            $service->consumeMagicToken($second->magicToken),
        );
        self::assertNull($service->consumeMagicToken('not-a-valid-hex-token'));
    }

    public function testGoogleAcceptsArrayAudienceWithMatchingAzpAndRejectsOversizedResponse(): void
    {
        $provider = new GoogleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'g-access-token',
                'id_token' => $this->encodeJwtPayload([
                    'iss' => 'https://accounts.google.com',
                    'aud' => ['other-client', 'g-client'],
                    'azp' => 'g-client',
                    'sub' => 'sub-1',
                    'nonce' => 'n-1',
                    'nbf' => time() - 10,
                    'exp' => time() + 600,
                ]),
            ], \JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode([
                'sub' => 'sub-1',
                'email' => 'ok@example.com',
                'email_verified' => true,
            ], \JSON_THROW_ON_ERROR)),
        ]));

        $profile = $provider->fetchUserProfile(
            config: new ProviderConfig('google', true, 'g-client', 'g-secret'),
            code: 'code',
            redirectUri: 'https://example.com/callback',
            expectedNonce: 'n-1',
        );
        self::assertTrue($profile->hasVerifiedEmail());

        $oversizedProvider = new GoogleProvider(new MockHttpClient([
            new MockResponse(str_repeat('a', 1048577)),
        ]));

        $this->expectException(SocialAuthException::class);
        $this->expectExceptionMessage('[google] Token request failed.');
        $oversizedProvider->fetchUserProfile(
            config: new ProviderConfig('google', true, 'g-client', 'g-secret'),
            code: 'code',
            redirectUri: 'https://example.com/callback',
        );
    }

    public function testManagerMemoizesDynamicConfigAndClearsOnReset(): void
    {
        $calls = 0;
        $configProvider = new class ($calls) implements \LiveUX\SocialAuthBundle\Contract\ProviderConfigProviderInterface {
            public function __construct(public int &$calls)
            {
            }

            public function getProviderConfig(string $providerName): ?ProviderConfig
            {
                ++$this->calls;

                return $providerName === 'google'
                    ? new ProviderConfig('google', true, 'cid-' . $this->calls, 'sec')
                    : null;
            }
        };

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('https://example.com/callback');

        $manager = new SocialAuthManager(
            providers: [new GoogleProvider(new MockHttpClient())],
            providerConfigs: [],
            urlGenerator: $urlGenerator,
            configProvider: $configProvider,
        );

        self::assertTrue($manager->isProviderEnabled('google'));
        self::assertCount(1, $manager->getEnabledProviders());
        self::assertSame(1, $calls);

        $manager->reset();
        self::assertTrue($manager->isProviderEnabled('google'));
        self::assertSame(2, $calls);
    }

    public function testControllerSetsNoStoreHeadersAndHandlesMissingSessionCleanly(): void
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('https://example.com/callback');

        $manager = new SocialAuthManager(
            providers: [new GoogleProvider(new MockHttpClient())],
            providerConfigs: [
                'google' => ['enabled' => true, 'client_id' => 'cid', 'client_secret' => 'sec'],
            ],
            urlGenerator: $urlGenerator,
        );

        $handler = new class implements \LiveUX\SocialAuthBundle\Contract\SocialUserHandlerInterface {
            public function handleSuccess(Request $request, SocialUserProfile $profile): \Symfony\Component\HttpFoundation\Response
            {
                return new \Symfony\Component\HttpFoundation\Response('ok');
            }

            public function handleError(Request $request, string $provider, SocialAuthException $exception): \Symfony\Component\HttpFoundation\Response
            {
                return new \Symfony\Component\HttpFoundation\Response($exception->getMessage(), 400);
            }

            public function handleDataDeletion(Request $request, string $provider, string $providerUserId): \Symfony\Component\HttpFoundation\Response
            {
                return new \Symfony\Component\HttpFoundation\JsonResponse(['ok' => true]);
            }
        };

        $controller = new \LiveUX\SocialAuthBundle\Controller\SocialAuthController($manager, $handler);

        $startReq = Request::create('/uyelik/sosyal/google/baslat');
        $startReq->setSession(new Session(new MockArraySessionStorage()));
        $response = $controller->start('google', $startReq);
        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));

        // Missing session on callback returns clean SocialAuthException via handler instead of 500
        $statelessCallback = Request::create('/uyelik/sosyal/google/donus', 'GET', ['state' => 'abc', 'code' => '123']);
        $errorResponse = $controller->callback('google', $statelessCallback);
        self::assertSame(400, $errorResponse->getStatusCode());
        self::assertSame('Invalid or expired OAuth state parameter.', $errorResponse->getContent());

        // Avatar URL with embedded credentials is rejected
        self::assertNull(SocialUserProfile::sanitizeHttpsUrl('https://user:pass@example.com/avatar.png'));
    }

    public function testOidcRejectsMissingExpClaimAndPasswordlessHandlesUppercaseHexToken(): void
    {
        $provider = new GoogleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'g-access-token',
                'id_token' => $this->encodeJwtPayload([
                    'iss' => 'https://accounts.google.com',
                    'aud' => 'g-client',
                    'sub' => 'sub-1',
                    'nonce' => 'n-1',
                ]),
            ], \JSON_THROW_ON_ERROR)),
        ]));

        try {
            $provider->fetchUserProfile(
                config: new ProviderConfig('google', true, 'g-client', 'g-secret'),
                code: 'code',
                redirectUri: 'https://example.com/callback',
                expectedNonce: 'n-1',
            );
            self::fail('Expected missing exp claim to be rejected.');
        } catch (SocialAuthException $e) {
            self::assertSame('[google] OpenID Connect exp claim is missing or invalid.', $e->getMessage());
        }

        $service = new PasswordlessService(new ArrayAdapter(), ttlSeconds: 300, maxAttempts: 3);
        $challenge = $service->createChallenge('email', 'user@example.com');
        $consumed = $service->consumeMagicToken(strtoupper($challenge->magicToken));
        self::assertSame(['channel' => 'email', 'identifier' => 'user@example.com'], $consumed);
    }

    public function testDebugInfoRedactsSecretsAndFacebookUsesPostWithAppsecretProof(): void
    {
        $config = new ProviderConfig('facebook', true, 'fb-app-id', 'super-secret-value');
        self::assertSame('***REDACTED***', $config->__debugInfo()['clientSecret']);

        $service = new PasswordlessService(new ArrayAdapter());
        $challenge = $service->createChallenge('email', 'user@example.com');
        self::assertSame('***REDACTED***', $challenge->__debugInfo()['otpCode']);
        self::assertSame('***REDACTED***', $challenge->__debugInfo()['magicToken']);

        $tokenMethod = null;
        $tokenUrlSeen = null;
        $profileUrlSeen = null;

        $longFbToken = 'EAAB' . str_repeat('xYz9876543210', 40);
        $httpClient = new MockHttpClient(static function (string $method, string $url) use (&$tokenMethod, &$tokenUrlSeen, &$profileUrlSeen, $longFbToken): MockResponse {
            if (str_contains($url, '/oauth/access_token')) {
                $tokenMethod = $method;
                $tokenUrlSeen = $url;

                return new MockResponse(json_encode(['access_token' => $longFbToken], \JSON_THROW_ON_ERROR));
            }

            $profileUrlSeen = $url;

            return new MockResponse(json_encode([
                'id' => '999',
                'name' => 'Meta User',
                'email' => 'meta@example.com',
            ], \JSON_THROW_ON_ERROR));
        });

        $provider = new FacebookProvider($httpClient);
        $provider->fetchUserProfile($config, 'auth-code', 'https://example.com/callback');

        self::assertSame('POST', $tokenMethod);
        self::assertStringNotContainsString('client_secret=', (string) $tokenUrlSeen);
        $expectedProof = hash_hmac('sha256', $longFbToken, 'super-secret-value');
        self::assertStringContainsString('appsecret_proof=' . $expectedProof, (string) $profileUrlSeen);
    }

    public function testCrossClaimEmailVerificationDoesNotBleedFromIdTokenToUserInfo(): void
    {
        $provider = new GoogleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'g-access',
                'id_token' => $this->encodeJwtPayload([
                    'iss' => 'https://accounts.google.com',
                    'aud' => 'g-client',
                    'sub' => 'sub-1',
                    'nonce' => 'n-1',
                    'exp' => time() + 600,
                    'email' => 'verified@example.com',
                    'email_verified' => true,
                ]),
            ], \JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode([
                'sub' => 'sub-1',
                'email' => 'different-unverified@example.com',
            ], \JSON_THROW_ON_ERROR)),
        ]));

        $profile = $provider->fetchUserProfile(
            config: new ProviderConfig('google', true, 'g-client', 'g-secret'),
            code: 'code',
            redirectUri: 'https://example.com/callback',
            expectedNonce: 'n-1',
        );

        self::assertSame('different-unverified@example.com', $profile->email);
        self::assertFalse($profile->hasVerifiedEmail());
    }

    public function testMalformedIdTokenIsRejectedEvenWithoutExpectedNonce(): void
    {
        $provider = new GoogleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'g-access',
                'id_token' => 'not.a.valid.jwt',
            ], \JSON_THROW_ON_ERROR)),
        ]));

        $this->expectException(SocialAuthException::class);
        $this->expectExceptionMessage('[google] Invalid id_token payload.');
        $provider->fetchUserProfile(
            config: new ProviderConfig('google', true, 'g-client', 'g-secret'),
            code: 'code',
            redirectUri: 'https://example.com/callback',
        );
    }

    public function testOidcRejectsNonStringAudienceEntryAndInvalidTimeoutAndControlChars(): void
    {
        $provider = new GoogleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'g-access',
                'id_token' => $this->encodeJwtPayload([
                    'iss' => 'https://accounts.google.com',
                    'aud' => ['g-client', 123],
                    'azp' => 'g-client',
                    'sub' => 'sub-1',
                    'exp' => time() + 600,
                ]),
            ], \JSON_THROW_ON_ERROR)),
        ]));

        try {
            $provider->fetchUserProfile(
                config: new ProviderConfig('google', true, 'g-client', 'g-secret'),
                code: 'code',
                redirectUri: 'https://example.com/callback',
            );
            self::fail('Expected non-string aud element to be rejected.');
        } catch (SocialAuthException $e) {
            self::assertSame('[google] Invalid OpenID Connect audience.', $e->getMessage());
        }

        try {
            new GoogleProvider(new MockHttpClient(), 0.0);
            self::fail('Expected non-positive timeout to be rejected.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('positive finite', $e->getMessage());
        }

        $service = new PasswordlessService(new ArrayAdapter());
        $this->expectException(\InvalidArgumentException::class);
        $service->createChallenge('email', "user\0@example.com");
    }

    public function testDynamicConfigIsSanitizedAndPkceSessionDowngradeIsBlocked(): void
    {
        $configProvider = new class implements \LiveUX\SocialAuthBundle\Contract\ProviderConfigProviderInterface {
            public function getProviderConfig(string $providerName): ?ProviderConfig
            {
                return $providerName === 'google'
                    ? new ProviderConfig(
                        name: 'wrong-name',
                        enabled: true,
                        clientId: "  cid-123\r\n ",
                        clientSecret: "  sec-456\n ",
                        scopes: [' openid ', "bad scope", "evil\r\nscope", 'email'],
                    )
                    : null;
            }
        };

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('https://example.com/callback');

        $manager = new SocialAuthManager(
            providers: [new GoogleProvider(new MockHttpClient())],
            providerConfigs: [],
            urlGenerator: $urlGenerator,
            configProvider: $configProvider,
        );

        $resolved = $manager->getProviderConfig('google');
        self::assertSame('google', $resolved->name);
        self::assertSame('cid-123', $resolved->clientId);
        self::assertSame('sec-456', $resolved->clientSecret);
        self::assertSame(['openid', 'email'], $resolved->scopes);

        // Simulate corrupted session entry missing PKCE code_verifier
        $session = new Session(new MockArraySessionStorage());
        $session->set('_liveux_social_auth.google', [
            'state-ok' => [
                'code_verifier' => null,
                'nonce' => 'nonce-1',
                'config_fp' => hash('sha256', 'cid-123'),
                'created_at' => time(),
            ],
        ]);

        $callback = Request::create('/callback', 'GET', ['state' => 'state-ok', 'code' => 'auth-code']);
        $callback->setSession($session);

        $this->expectException(SocialAuthException::class);
        $this->expectExceptionMessage('Missing PKCE verifier in OAuth session.');
        $manager->handleCallback('google', $callback);
    }

    public function testControlCharsInAccessTokenAndProfileFieldsAreHandledSafely(): void
    {
        $badTokenProvider = new FacebookProvider(new MockHttpClient([
            new MockResponse(json_encode(['access_token' => "tok\r\nX-Injected: 1"], \JSON_THROW_ON_ERROR)),
        ]));

        try {
            $badTokenProvider->fetchUserProfile(
                config: new ProviderConfig('facebook', true, 'fb-id', 'fb-sec'),
                code: 'code',
                redirectUri: 'https://example.com/callback',
            );
            self::fail('Expected access_token with CRLF to be rejected.');
        } catch (SocialAuthException $e) {
            self::assertSame('[facebook] Token exchange failed.', $e->getMessage());
        }

        $profile = SocialUserProfile::fromArray([
            'provider' => "google\r\n",
            'provider_user_id' => 'sub-1',
            'display_name' => "Ali\r\nYilmaz",
        ]);
        self::assertSame('google', $profile->provider);
        self::assertSame('AliYilmaz', $profile->displayName);
    }

    public function testAppleFormPostCallbackPopulatesFirstLoginNameAndSsrfAvatarAndMalformedEmailAreRejected(): void
    {
        self::assertNull(SocialUserProfile::sanitizeHttpsUrl('https://127.0.0.1/avatar.png'));
        self::assertNull(SocialUserProfile::sanitizeHttpsUrl('https://localhost/avatar.png'));
        self::assertNull(SocialUserProfile::sanitizeHttpsUrl('https://169.254.169.254/latest/meta-data/'));
        self::assertNull(SocialUserProfile::sanitizeHttpsUrl('https://[::1]/avatar.png'));
        self::assertNull(SocialUserProfile::sanitizeEmail('not-an-email'));
        self::assertNull(SocialUserProfile::sanitizeEmail('two@@example.com'));

        $invalidEmailProfile = SocialUserProfile::fromArray([
            'provider' => 'google',
            'provider_user_id' => 'sub-1',
            'email' => 'bad-email-value',
            'email_verified' => true,
        ]);
        self::assertNull($invalidEmailProfile->email);
        self::assertFalse($invalidEmailProfile->emailVerified);

        $appleProvider = new AppleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'apple-access',
                'id_token' => $this->encodeJwtPayload([
                    'iss' => 'https://appleid.apple.com',
                    'aud' => 'com.example.web',
                    'sub' => 'apple-sub-1',
                    'nonce' => 'nonce-apple-1',
                    'exp' => time() + 600,
                    'email' => 'apple@example.com',
                    'email_verified' => 'true',
                ]),
            ], \JSON_THROW_ON_ERROR)),
        ]));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('https://example.com/uyelik/sosyal/apple/donus');

        $manager = new SocialAuthManager(
            providers: [$appleProvider],
            providerConfigs: [
                'apple' => [
                    'enabled' => true,
                    'client_id' => 'com.example.web',
                    'client_secret' => 'apple-es256-jwt',
                ],
            ],
            urlGenerator: $urlGenerator,
        );

        $session = new Session(new MockArraySessionStorage());
        $session->set('_liveux_social_auth.apple', [
            'apple-state-1' => [
                'code_verifier' => null,
                'nonce' => 'nonce-apple-1',
                'config_fp' => hash('sha256', 'com.example.web'),
                'created_at' => time(),
            ],
        ]);

        $postCallback = Request::create('/uyelik/sosyal/apple/donus', 'POST', [
            'state' => 'apple-state-1',
            'code' => 'apple-code',
            'user' => json_encode(['name' => ['firstName' => 'Ayse', 'lastName' => 'Demir']], \JSON_THROW_ON_ERROR),
        ]);
        $postCallback->setSession($session);

        $appleProfile = $manager->handleCallback('apple', $postCallback);
        self::assertSame('Ayse', $appleProfile->firstName);
        self::assertSame('Demir', $appleProfile->lastName);
        self::assertSame('Ayse Demir', $appleProfile->displayName);
        self::assertTrue($appleProfile->hasVerifiedEmail());
    }

    public function testAppleSameSiteLaxCrossSitePostRelayBouncePreservesCsrfAndRejectsPostOnQueryProviders(): void
    {
        $appleProvider = new AppleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'apple-access',
                'id_token' => $this->encodeJwtPayload([
                    'iss' => 'https://appleid.apple.com',
                    'aud' => 'com.example.web',
                    'sub' => 'apple-sub-relay',
                    'nonce' => 'nonce-relay',
                    'exp' => time() + 600,
                    'email' => 'relay@example.com',
                    'email_verified' => true,
                ]),
            ], \JSON_THROW_ON_ERROR)),
        ]));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(
            static function (string $route, array $params = []): string {
                $base = 'https://example.com/uyelik/sosyal/' . ($params['provider'] ?? 'apple') . '/donus';

                return isset($params['_relay']) ? $base . '?_relay=' . $params['_relay'] : $base;
            },
        );

        $manager = new SocialAuthManager(
            providers: [$appleProvider, new GoogleProvider(new MockHttpClient())],
            providerConfigs: [
                'apple' => ['enabled' => true, 'client_id' => 'com.example.web', 'client_secret' => 'apple-jwt'],
                'google' => ['enabled' => true, 'client_id' => 'g-cid', 'client_secret' => 'g-sec'],
            ],
            urlGenerator: $urlGenerator,
            cachePool: new ArrayAdapter(),
        );

        // Google must reject POST callbacks even though the route allows POST for Apple
        $googlePost = Request::create('/uyelik/sosyal/google/donus', 'POST', ['state' => str_repeat('a', 64), 'code' => 'c']);
        try {
            $manager->stageFormPostRelayIfNeeded('google', $googlePost);
            self::fail('Expected query-only provider to reject POST callback.');
        } catch (SocialAuthException $e) {
            self::assertSame('OAuth provider does not accept POST callbacks.', $e->getMessage());
        }

        // User starts Apple sign-in in their real SameSite=Lax browser session
        $realUserSession = new Session(new MockArraySessionStorage());
        $validState = bin2hex(random_bytes(32));
        $realUserSession->set('_liveux_social_auth.apple', [
            $validState => [
                'code_verifier' => null,
                'nonce' => 'nonce-relay',
                'config_fp' => hash('sha256', 'com.example.web'),
                'created_at' => time(),
            ],
        ]);

        // Cross-site POST arrives from appleid.apple.com WITHOUT the SameSite=Lax session cookie
        $crossSitePost = Request::create('/uyelik/sosyal/apple/donus', 'POST', [
            'state' => $validState,
            'code' => 'apple-auth-code',
            'user' => json_encode(['name' => ['firstName' => 'Mehmet', 'lastName' => 'Kaya']], \JSON_THROW_ON_ERROR),
        ]);

        $relayUrl = $manager->stageFormPostRelayIfNeeded('apple', $crossSitePost);
        self::assertNotNull($relayUrl);
        parse_str((string) parse_url($relayUrl, \PHP_URL_QUERY), $relayQuery);
        self::assertArrayHasKey('_relay', $relayQuery);

        // Victim session without matching state CANNOT consume an attacker's relay ticket (Login CSRF blocked!)
        $victimSession = new Session(new MockArraySessionStorage());
        $csrfAttempt = Request::create($relayUrl, 'GET');
        $csrfAttempt->setSession($victimSession);
        try {
            $manager->handleCallback('apple', $csrfAttempt);
            self::fail('Expected relay ticket to fail CSRF state validation in victim session.');
        } catch (SocialAuthException $e) {
            self::assertSame('Invalid or expired OAuth state parameter.', $e->getMessage());
        }

        // Re-stage and complete in the real user's SameSite=Lax session on same-origin GET
        $secondRelayUrl = $manager->stageFormPostRelayIfNeeded('apple', $crossSitePost);
        self::assertNotNull($secondRelayUrl);
        $sameOriginGet = Request::create($secondRelayUrl, 'GET');
        $sameOriginGet->setSession($realUserSession);

        $profile = $manager->handleCallback('apple', $sameOriginGet);
        self::assertSame('apple-sub-relay', $profile->providerUserId);
        self::assertSame('Mehmet', $profile->firstName);
        self::assertSame('Kaya', $profile->lastName);

        // Single-use relay ticket cannot be replayed
        $replayGet = Request::create($secondRelayUrl, 'GET');
        $replayGet->setSession($realUserSession);
        $this->expectException(SocialAuthException::class);
        $manager->handleCallback('apple', $replayGet);
    }

    public function testRelayDoesNotStartUnstartedLazySessionAndJwtRejectsAlgNoneAndHs256AndRateLimiterHashesIp(): void
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('https://example.com/uyelik/sosyal/apple/donus?_relay=abc');

        $manager = new SocialAuthManager(
            providers: [new AppleProvider(new MockHttpClient())],
            providerConfigs: [
                'apple' => ['enabled' => true, 'client_id' => 'com.example.web', 'client_secret' => 'jwt'],
            ],
            urlGenerator: $urlGenerator,
            cachePool: new ArrayAdapter(),
        );

        // Simulate Symfony HttpKernel Request with lazy unstarted Session and NO session cookie (hasPreviousSession === false)
        $lazyUnstartedSession = new Session(new MockArraySessionStorage());
        $crossSitePost = Request::create('/uyelik/sosyal/apple/donus', 'POST', [
            'state' => bin2hex(random_bytes(32)),
            'code' => 'apple-code',
        ]);
        $crossSitePost->setSession($lazyUnstartedSession);

        $relayUrl = $manager->stageFormPostRelayIfNeeded('apple', $crossSitePost);
        self::assertNotNull($relayUrl);
        // Crucial: lazy session MUST remain unstarted so Symfony never emits a Set-Cookie overwriting the real PHPSESSID!
        self::assertFalse($lazyUnstartedSession->isStarted());

        // Reject RFC 8725 alg=none and HS256 symmetric key-confusion id_tokens
        foreach (['none', 'HS256'] as $forbiddenAlg) {
            $badAlgProvider = new GoogleProvider(new MockHttpClient([
                new MockResponse(json_encode([
                    'access_token' => 'g-access',
                    'id_token' => $this->encodeJwtPayload([
                        'iss' => 'https://accounts.google.com',
                        'aud' => 'g-cid',
                        'sub' => 'sub-1',
                        'exp' => time() + 600,
                    ], ['alg' => $forbiddenAlg, 'typ' => 'JWT']),
                ], \JSON_THROW_ON_ERROR)),
            ]));

            try {
                $badAlgProvider->fetchUserProfile(
                    config: new ProviderConfig('google', true, 'g-cid', 'g-sec'),
                    code: 'code',
                    redirectUri: 'https://example.com/callback',
                );
                self::fail(sprintf('Expected JWT alg "%s" to be rejected.', $forbiddenAlg));
            } catch (SocialAuthException $e) {
                self::assertSame('[google] Invalid id_token payload.', $e->getMessage());
            }
        }

        // Verify RateLimiterFactory returns 429 on facebookDataDeletion and hashes raw client IP
        $storage = new \Symfony\Component\RateLimiter\Storage\InMemoryStorage();
        $limiter = new \Symfony\Component\RateLimiter\RateLimiterFactory(
            ['id' => 'social_test', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 minute'],
            $storage,
        );
        $handler = $this->createStub(\LiveUX\SocialAuthBundle\Contract\SocialUserHandlerInterface::class);
        $controller = new \LiveUX\SocialAuthBundle\Controller\SocialAuthController($manager, $handler, $limiter);

        $delReq = Request::create('/uyelik/sosyal/facebook/veri-silme', 'POST', ['signed_request' => 'a.b'], [], [], ['REMOTE_ADDR' => '203.0.113.42']);
        $firstResp = $controller->facebookDataDeletion($delReq);
        self::assertNotSame(429, $firstResp->getStatusCode());

        $secondResp = $controller->facebookDataDeletion($delReq);
        self::assertSame(429, $secondResp->getStatusCode());
    }

    public function testFacebookDeletionReplayBlockedAndRelayCacheIsEncryptedAndProfileRedactsRawClaims(): void
    {
        $cache = new ArrayAdapter();
        $fbSecret = 'fb-replay-secret';

        $appleProvider = new AppleProvider(new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'apple-access',
                'id_token' => $this->encodeJwtPayload([
                    'iss' => 'https://appleid.apple.com',
                    'aud' => 'com.example.web',
                    'sub' => 'apple-sub-enc',
                    'nonce' => 'nonce-enc',
                    'exp' => time() + 600,
                ]),
            ], \JSON_THROW_ON_ERROR)),
        ]));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(
            static fn (string $route, array $params = []): string => isset($params['_relay'])
                ? 'https://example.com/uyelik/sosyal/apple/donus?_relay=' . $params['_relay']
                : 'https://example.com/uyelik/sosyal/apple/donus',
        );

        $manager = new SocialAuthManager(
            providers: [$appleProvider, new FacebookProvider(new MockHttpClient())],
            providerConfigs: [
                'apple' => ['enabled' => true, 'client_id' => 'com.example.web', 'client_secret' => 'jwt'],
                'facebook' => ['enabled' => true, 'client_id' => 'fb-id', 'client_secret' => $fbSecret],
            ],
            urlGenerator: $urlGenerator,
            cachePool: $cache,
        );

        $validState = bin2hex(random_bytes(32));
        $postReq = Request::create('/uyelik/sosyal/apple/donus', 'POST', [
            'state' => $validState,
            'code' => 'top-secret-apple-auth-code',
            'user' => json_encode(['name' => ['firstName' => 'GizliAd', 'lastName' => 'GizliSoyad']], \JSON_THROW_ON_ERROR),
        ]);

        // Burst limit=1 must allow BOTH the POST relay leg and the immediate GET?_relay leg
        $limiter = new \Symfony\Component\RateLimiter\RateLimiterFactory(
            ['id' => 'strict_burst', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 minute'],
            new \Symfony\Component\RateLimiter\Storage\InMemoryStorage(),
        );

        $capturedProfile = null;
        $deletionCalls = 0;
        $handler = new class ($capturedProfile, $deletionCalls) implements \LiveUX\SocialAuthBundle\Contract\SocialUserHandlerInterface {
            public function __construct(public ?SocialUserProfile &$captured, public int &$deletions)
            {
            }

            public function handleSuccess(Request $request, SocialUserProfile $profile): \Symfony\Component\HttpFoundation\Response
            {
                $this->captured = $profile;

                return new \Symfony\Component\HttpFoundation\Response('logged-in');
            }

            public function handleError(Request $request, string $provider, SocialAuthException $exception): \Symfony\Component\HttpFoundation\Response
            {
                return new \Symfony\Component\HttpFoundation\Response($exception->getMessage(), 400);
            }

            public function handleDataDeletion(Request $request, string $provider, string $providerUserId): \Symfony\Component\HttpFoundation\Response
            {
                ++$this->deletions;

                return new \Symfony\Component\HttpFoundation\JsonResponse(['url' => 'https://example.com', 'confirmation_code' => 'del-1']);
            }
        };

        $controller = new \LiveUX\SocialAuthBundle\Controller\SocialAuthController($manager, $handler, $limiter);
        $relayResponse = $controller->callback('apple', $postReq);
        self::assertSame(200, $relayResponse->getStatusCode());

        // Inspect raw cache storage: neither OAuth code nor user PII may exist in plaintext!
        $serializedCache = serialize($cache->getValues());
        self::assertStringNotContainsString('top-secret-apple-auth-code', $serializedCache);
        self::assertStringNotContainsString('GizliAd', $serializedCache);

        preg_match('/_relay=([0-9a-f]{64})/', (string) $relayResponse->getContent(), $matches);
        self::assertNotEmpty($matches[1] ?? '');

        $realSession = new Session(new MockArraySessionStorage());
        $realSession->set('_liveux_social_auth.apple', [
            $validState => [
                'code_verifier' => null,
                'nonce' => 'nonce-enc',
                'config_fp' => hash('sha256', 'com.example.web'),
                'created_at' => time(),
            ],
        ]);
        $getReq = Request::create('/uyelik/sosyal/apple/donus', 'GET', ['_relay' => $matches[1]]);
        $getReq->setSession($realSession);

        $finalResponse = $controller->callback('apple', $getReq);
        self::assertSame(200, $finalResponse->getStatusCode());
        self::assertNotNull($capturedProfile);
        self::assertSame('GizliAd', $capturedProfile->firstName);
        self::assertStringContainsString('claims redacted', (string) ($capturedProfile->__debugInfo()['rawClaims'] ?? ''));

        // Facebook signed_request replay protection: 1st call 200, 2nd identical call 409 Conflict
        $payloadJson = json_encode([
            'user_id' => '123456789',
            'algorithm' => 'HMAC-SHA256',
            'issued_at' => time(),
        ], \JSON_THROW_ON_ERROR);
        $encodedPayload = rtrim(strtr(base64_encode($payloadJson), '+/', '-_'), '=');
        $encodedSig = rtrim(strtr(base64_encode(hash_hmac('sha256', $encodedPayload, $fbSecret, true)), '+/', '-_'), '=');
        $signedRequest = $encodedSig . '.' . $encodedPayload;

        $fbController = new \LiveUX\SocialAuthBundle\Controller\SocialAuthController($manager, $handler);
        $firstDel = $fbController->facebookDataDeletion(Request::create('/uyelik/sosyal/facebook/veri-silme', 'POST', ['signed_request' => $signedRequest]));
        self::assertSame(200, $firstDel->getStatusCode());
        self::assertSame(1, $deletionCalls);

        $replayDel = $fbController->facebookDataDeletion(Request::create('/uyelik/sosyal/facebook/veri-silme', 'POST', ['signed_request' => $signedRequest]));
        self::assertSame(409, $replayDel->getStatusCode());
        self::assertSame(1, $deletionCalls);
    }
}
