<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Auth;

use CaptainPbx\CaptainCore\Security\PortalReadonlyGuard;
use PHPUnit\Framework\TestCase;

final class PortalReadonlyGuardTest extends TestCase
{
    public function testReadsStayOpenAndWritesStayClosed(): void
    {
        self::assertTrue(PortalReadonlyGuard::allows('GET', '/api/v1/portal/home'));
        self::assertTrue(PortalReadonlyGuard::allows('GET', '/api/v1/cdr/calls/01ARZ3NDEKTSV4RRFFQ69G5FAV/recording'));
        self::assertTrue(PortalReadonlyGuard::allows('POST', '/api/v1/auth/logout'));
        self::assertTrue(PortalReadonlyGuard::allows('POST', '/api/v1/portal/events/ticket'));
        self::assertTrue(PortalReadonlyGuard::allows('POST', '/api/v1/auth/mfa/verify'));
        self::assertFalse(PortalReadonlyGuard::allows('POST', '/api/v1/portal/phone/session'));
        self::assertFalse(PortalReadonlyGuard::allows('PATCH', '/api/v1/portal/features'));
        self::assertFalse(PortalReadonlyGuard::allows('PUT', '/api/v1/auth/preferences'));
        self::assertFalse(PortalReadonlyGuard::allows('DELETE', '/api/v1/voicemail/messages/01ARZ3NDEKTSV4RRFFQ69G5FAV'));
        self::assertFalse(PortalReadonlyGuard::allows('POST', '/api/v1/queue-command/actions'));
        self::assertFalse(PortalReadonlyGuard::allows('POST', '/api/v1/auth/password'));
        self::assertFalse(PortalReadonlyGuard::allows('GET', '/api/v1/extensions/01ARZ3NDEKTSV4RRFFQ69G5FAV/sip-secret'));
        self::assertFalse(PortalReadonlyGuard::allows('GET', '/api/v1/extensions/01ARZ3NDEKTSV4RRFFQ69G5FAV/web-password'));
        self::assertFalse(PortalReadonlyGuard::allows('GET', '/api/v1/users/01ARZ3NDEKTSV4RRFFQ69G5FAV/password'));
    }
}
