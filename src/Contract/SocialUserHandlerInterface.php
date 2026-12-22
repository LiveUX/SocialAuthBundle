<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Contract;

use LiveUX\SocialAuthBundle\Exception\SocialAuthException;
use LiveUX\SocialAuthBundle\Model\SocialUserProfile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Implemented by the host application to link, authenticate, or onboard a user
 * after the bundle finishes OAuth 2.0 / OIDC verification.
 */
interface SocialUserHandlerInterface
{
    public function handleSuccess(Request $request, SocialUserProfile $profile): Response;

    public function handleError(Request $request, string $provider, SocialAuthException $exception): Response;

    public function handleDataDeletion(Request $request, string $provider, string $providerUserId): Response;
}
