<?php

declare(strict_types=1);

namespace LiveUX\SocialAuthBundle\Enum;

enum SocialProvider: string
{
    case GOOGLE = 'google';
    case FACEBOOK = 'facebook';
    case LINKEDIN = 'linkedin';
    case MICROSOFT = 'microsoft';
    case APPLE = 'apple';

    public function label(): string
    {
        return match ($this) {
            self::GOOGLE => 'Google',
            self::FACEBOOK => 'Facebook',
            self::LINKEDIN => 'LinkedIn',
            self::MICROSOFT => 'Microsoft',
            self::APPLE => 'Apple',
        };
    }

    /**
     * @return list<string>
     */
    public function defaultScopes(): array
    {
        return match ($this) {
            self::GOOGLE => ['openid', 'email', 'profile'],
            self::FACEBOOK => ['email', 'public_profile'],
            self::LINKEDIN => ['openid', 'profile', 'email'],
            self::MICROSOFT => ['openid', 'email', 'profile', 'User.Read'],
            self::APPLE => ['name', 'email'],
        };
    }
}
