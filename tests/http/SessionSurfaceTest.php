<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Http;

use CaptainPbx\CaptainCore\Http\SessionSurface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SessionSurfaceTest extends TestCase
{
    public function testPortalApiPathIsPortalWithoutHeader(): void
    {
        $request = Request::create('/api/v1/portal/home');
        self::assertSame(SessionSurface::Portal, SessionSurface::fromRequest($request));
    }

    public function testSharedApiUsesHeader(): void
    {
        $admin = Request::create('/api/v1/auth/me');
        self::assertSame(SessionSurface::Admin, SessionSurface::fromRequest($admin));

        $portal = Request::create('/api/v1/auth/me');
        $portal->headers->set(SessionSurface::HEADER, 'portal');
        self::assertSame(SessionSurface::Portal, SessionSurface::fromRequest($portal));
    }

    public function testAdminLoginIgnoresPortalHeader(): void
    {
        $request = Request::create('/api/v1/auth/login', 'POST');
        $request->headers->set(SessionSurface::HEADER, 'portal');
        self::assertSame(SessionSurface::Admin, SessionSurface::fromRequest($request));
    }

    public function testPortalLoginIsPortalSurface(): void
    {
        $request = Request::create('/api/v1/portal/login', 'POST');
        $request->headers->set(SessionSurface::HEADER, 'admin');
        self::assertSame(SessionSurface::Portal, SessionSurface::fromRequest($request));
    }

    public function testCookieNamesStayIndependent(): void
    {
        self::assertSame('CAPTAINPORTAL', SessionSurface::Portal->cookieName('CAPTAINSESSID'));
        self::assertSame('CAPTAINSESSID', SessionSurface::Admin->cookieName('CAPTAINPORTAL'));
        self::assertSame('__Host-CAPTAINPORTAL', SessionSurface::Portal->cookieName('__Host-CAPTAINSESSID'));
        self::assertSame('__Host-CAPTAINSESSID', SessionSurface::Admin->cookieName('__Host-CAPTAINPORTAL'));
    }
}
