<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Admin SPA (`/`) and user portal (`/portal`) keep separate PHP sessions so
 * signing into one surface cannot hijack the other.
 */
enum SessionSurface: string
{
    case Admin = 'admin';
    case Portal = 'portal';

    public const HEADER = 'X-Captain-Surface';
    public const COOKIE_ADMIN = 'CAPTAINSESSID';
    public const COOKIE_PORTAL = 'CAPTAINPORTAL';
    public const COOKIE_ADMIN_HOST = '__Host-CAPTAINSESSID';
    public const COOKIE_PORTAL_HOST = '__Host-CAPTAINPORTAL';

    public static function fromRequest(Request $request): self
    {
        $path = $request->getPathInfo();
        if ($path === '/api/v1/portal' || str_starts_with($path, '/api/v1/portal/')) {
            return self::Portal;
        }
        // Admin sign-in always binds the admin cookie, even if a portal tab sent the header.
        if ($path === '/api/v1/auth/login') {
            return self::Admin;
        }
        $header = strtolower(trim((string) $request->headers->get(self::HEADER)));

        return $header === self::Portal->value ? self::Portal : self::Admin;
    }

    public function cookieName(string $currentName): string
    {
        $host = str_starts_with($currentName, '__Host-');

        return match ($this) {
            self::Portal => $host ? self::COOKIE_PORTAL_HOST : self::COOKIE_PORTAL,
            self::Admin => $host ? self::COOKIE_ADMIN_HOST : self::COOKIE_ADMIN,
        };
    }
}
