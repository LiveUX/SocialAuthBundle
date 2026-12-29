<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Controller;

use LiveUX\SocialAuthBundle\Contract\SocialUserHandlerInterface;
use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Provider\FacebookProvider;
use LiveUX\SocialAuthBundle\Service\SocialAuthManager;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final class SocialAuthController
{
    public function __construct(
        private readonly SocialAuthManager $manager,
        private readonly SocialUserHandlerInterface $userHandler,
        private readonly ?RateLimiterFactory $rateLimiter = null,
    ) {
    }

    public function start(string $provider, Request $request): Response
    {
        if (!$this->consumeRateLimit('start', $request)) {
            return $this->userHandler->handleError(
                $request,
                $provider,
                new SocialAuthException('Too many social login attempts. Please try again later.'),
            );
        }

        try {
            $authorizationUrl = $this->manager->startAuthorization($provider, $request);
        } catch (SocialAuthException $e) {
            return $this->userHandler->handleError($request, $provider, $e);
        }

        $response = new RedirectResponse($authorizationUrl);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function callback(string $provider, Request $request): Response
    {
        $bucket = $request->isMethod('GET') && array_key_exists('_relay', $request->query->all())
            ? 'callback_relay'
            : 'callback';

        if (!$this->consumeRateLimit($bucket, $request)) {
            return $this->userHandler->handleError(
                $request,
                $provider,
                new SocialAuthException('Too many social login callback attempts. Please try again later.'),
            );
        }

        try {
            $relayUrl = $this->manager->stageFormPostRelayIfNeeded($provider, $request);
            if ($relayUrl !== null) {
                return self::buildFormPostRelayResponse($relayUrl);
            }

            $profile = $this->manager->handleCallback($provider, $request);
        } catch (SocialAuthException $e) {
            return $this->userHandler->handleError($request, $provider, $e);
        }

        return $this->userHandler->handleSuccess($request, $profile);
    }

    public function facebookDataDeletion(Request $request): Response
    {
        if (!$this->consumeRateLimit('data_deletion', $request)) {
            return self::noStoreJson(['error' => 'Too many requests.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $rawSignedRequest = $request->request->all()['signed_request'] ?? null;
        if (!is_string($rawSignedRequest)) {
            return self::noStoreJson(['error' => 'Invalid signed_request parameter.'], Response::HTTP_BAD_REQUEST);
        }

        $signedRequest = trim($rawSignedRequest);
        if (strlen($signedRequest) > 65536) {
            return self::noStoreJson(['error' => 'Invalid signed_request size.'], Response::HTTP_BAD_REQUEST);
        }
        if ($signedRequest === '' || !str_contains($signedRequest, '.')) {
            return self::noStoreJson(['error' => 'Invalid signed_request parameter.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $provider = $this->manager->getProvider('facebook');
            $config = $this->manager->getProviderConfig('facebook');
            if (!$provider instanceof FacebookProvider || !$config->isConfigured()) {
                return self::noStoreJson(['error' => 'Facebook provider is not configured.'], Response::HTTP_SERVICE_UNAVAILABLE);
            }

            $payload = $provider->parseSignedRequest($signedRequest, $config->clientSecret);
            $rawUserId = $payload['user_id'] ?? null;
            $userId = is_string($rawUserId) ? trim($rawUserId) : '';
            if ($userId === '' || strlen($userId) > 64 || !ctype_digit($userId)) {
                return self::noStoreJson(['error' => 'Invalid user_id in signed_request.'], Response::HTTP_BAD_REQUEST);
            }

            if (!$this->manager->consumeFacebookDeletionReplayGuard($signedRequest)) {
                return self::noStoreJson(['error' => 'Duplicate signed_request.'], Response::HTTP_CONFLICT);
            }

            $response = $this->userHandler->handleDataDeletion($request, 'facebook', $userId);
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');

            return $response;
        } catch (SocialAuthException) {
            return self::noStoreJson(['error' => 'Invalid signed_request.'], Response::HTTP_BAD_REQUEST);
        }
    }

    private static function buildFormPostRelayResponse(string $relayUrl): Response
    {
        $escapedUrl = htmlspecialchars($relayUrl, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta http-equiv="refresh" content="0;url=' . $escapedUrl . '">'
            . '<title>Redirecting</title></head><body></body></html>';

        $response = new Response($html, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function noStoreJson(array $payload, int $status): JsonResponse
    {
        $response = new JsonResponse($payload, $status);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    private function consumeRateLimit(string $action, Request $request): bool
    {
        if ($this->rateLimiter === null) {
            return true;
        }

        $ipHash = substr(hash('sha256', $request->getClientIp() ?? 'unknown'), 0, 32);
        $key = $action . ':' . $ipHash;

        return $this->rateLimiter->create($key)->consume(1)->isAccepted();
    }
}
