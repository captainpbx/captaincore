<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * What a view-only platform administrator may call.
 * Everything else is a change, a secret reveal, or a sign-in as someone else.
 */
final class PlatformReadonlyGuard
{
    /** @var array<string, true> */
    private const ALLOW = [
        'POST /api/v1/auth/logout' => true,
        'POST /api/v1/auth/password' => true,
        'POST /api/v1/auth/mfa/verify' => true,
        'POST /api/v1/auth/mfa/enroll/start' => true,
        'POST /api/v1/auth/mfa/enroll/confirm' => true,
        'PUT /api/v1/auth/preferences' => true,
        'POST /api/v1/tenants/select' => true,
    ];

    public static function allows(string $method, string $path, bool $reveal = false): bool
    {
        if ($reveal || self::isSecretRead($path)) {
            return false;
        }
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }

        return isset(self::ALLOW[$method . ' ' . $path]);
    }

    /** Reads that return a password or SIP secret. */
    public static function isSecretRead(string $path): bool
    {
        return str_ends_with($path, '/sip-secret')
            || str_ends_with($path, '/web-password')
            || (bool) preg_match('#/users/[^/]+/password$#', $path);
    }
}
