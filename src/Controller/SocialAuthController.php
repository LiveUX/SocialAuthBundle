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

        return new RedirectResponse($authorizationUrl);
    }

    public function callback(string $provider, Request $request): Response
    {
        if (!$this->consumeRateLimit('callback', $request)) {
            return $this->userHandler->handleError(
                $request,
                $provider,
                new SocialAuthException('Too many social login callback attempts. Please try again later.'),
            );
        }

        try {
            $profile = $this->manager->handleCallback($provider, $request);
        } catch (SocialAuthException $e) {
            return $this->userHandler->handleError($request, $provider, $e);
        }

        return $this->userHandler->handleSuccess($request, $profile);
    }

    public function facebookDataDeletion(Request $request): Response
    {
        $signedRequest = $request->request->getString('signed_request');
        if ($signedRequest === '') {
            return new JsonResponse(['error' => 'Missing signed_request parameter.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $provider = $this->manager->getProvider('facebook');
            $config = $this->manager->getProviderConfig('facebook');
            if (!$provider instanceof FacebookProvider || !$config->isConfigured()) {
                return new JsonResponse(['error' => 'Facebook provider is not configured.'], Response::HTTP_SERVICE_UNAVAILABLE);
            }

            $payload = $provider->parseSignedRequest($signedRequest, $config->clientSecret);
            $userId = is_string($payload['user_id'] ?? null) ? $payload['user_id'] : '';
            if ($userId === '') {
                return new JsonResponse(['error' => 'Missing user_id in signed_request.'], Response::HTTP_BAD_REQUEST);
            }

            return $this->userHandler->handleDataDeletion($request, 'facebook', $userId);
        } catch (SocialAuthException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    private function consumeRateLimit(string $action, Request $request): bool
    {
        if ($this->rateLimiter === null) {
            return true;
        }

        $key = $action . ':' . ($request->getClientIp() ?? 'unknown');

        return $this->rateLimiter->create($key)->consume(1)->isAccepted();
    }
}
