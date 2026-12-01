<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Portal view-only: read and play. Logout and the live-event ticket stay open.
 * Reads that reveal a password or SIP secret stay closed.
 */
final class PortalReadonlyGuard
{
    /** @var array<string, true> */
    private const ALLOW = [
        'POST /api/v1/auth/logout' => true,
        'POST /api/v1/portal/events/ticket' => true,
        'POST /api/v1/auth/mfa/verify' => true,
    ];

    public static function allows(string $method, string $path): bool
    {
        if (PlatformReadonlyGuard::isSecretRead($path)) {
            return false;
        }
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }

        return isset(self::ALLOW[$method . ' ' . $path]);
    }
}
