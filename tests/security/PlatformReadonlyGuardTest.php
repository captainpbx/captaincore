<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Auth;

use CaptainPbx\CaptainCore\Security\PlatformReadPermissions;
use CaptainPbx\CaptainCore\Security\PlatformReadonlyGuard;
use PHPUnit\Framework\TestCase;

final class PlatformReadonlyGuardTest extends TestCase
{
    public function testViewCallsStayOpenAndChangesStayClosed(): void
    {
        self::assertTrue(PlatformReadonlyGuard::allows('GET', '/api/v1/extensions'));
        self::assertTrue(PlatformReadonlyGuard::allows('POST', '/api/v1/tenants/select'));
        self::assertTrue(PlatformReadonlyGuard::allows('POST', '/api/v1/auth/logout'));
        self::assertTrue(PlatformReadonlyGuard::allows('PUT', '/api/v1/auth/preferences'));
        self::assertFalse(PlatformReadonlyGuard::allows('POST', '/api/v1/extensions/01ARZ3NDEKTSV4RRFFQ69G5FAV/portal-open'));
        self::assertFalse(PlatformReadonlyGuard::allows('PATCH', '/api/v1/extensions/01ARZ3NDEKTSV4RRFFQ69G5FAV'));
        self::assertFalse(PlatformReadonlyGuard::allows('GET', '/api/v1/extensions/01ARZ3NDEKTSV4RRFFQ69G5FAV/sip-secret'));
        self::assertFalse(PlatformReadonlyGuard::allows('GET', '/api/v1/extensions/01ARZ3NDEKTSV4RRFFQ69G5FAV/web-password'));
        self::assertFalse(PlatformReadonlyGuard::allows('GET', '/api/v1/users/01ARZ3NDEKTSV4RRFFQ69G5FAV/password'));
        self::assertFalse(PlatformReadonlyGuard::allows('GET', '/api/v1/trunks/01ARZ3NDEKTSV4RRFFQ69G5FAV', true));
        self::assertFalse(PlatformReadonlyGuard::allows('POST', '/api/v1/asterisk/apply'));
    }

    public function testApiKeysAndConnectAppsCannotBeMadeOrChanged(): void
    {
        $id = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
        self::assertTrue(PlatformReadonlyGuard::allows('GET', '/api/v1/api-tokens'));
        self::assertTrue(PlatformReadonlyGuard::allows('GET', '/api/v1/connect/apps'));
        foreach ([
            ['POST', '/api/v1/api-tokens'],
            ['PATCH', "/api/v1/api-tokens/$id"],
            ['DELETE', "/api/v1/api-tokens/$id"],
            ['POST', '/api/v1/connect/apps'],
            ['PUT', "/api/v1/connect/apps/$id"],
            ['PUT', "/api/v1/connect/apps/$id/enabled"],
            ['POST', "/api/v1/connect/apps/$id/rotate"],
            ['POST', "/api/v1/connect/apps/$id/test"],
            ['DELETE', "/api/v1/connect/apps/$id"],
            ['POST', '/api/v1/connect/flows'],
            ['PUT', "/api/v1/connect/flows/$id"],
            ['DELETE', "/api/v1/connect/flows/$id"],
            ['PUT', '/api/v1/connect/settings'],
            ['POST', "/api/v1/connect/deliveries/$id/retry"],
            ['POST', '/api/v1/connect/calls'],
            ['POST', '/api/v1/connect/calls/1763600000.101/hangup'],
            ['POST', '/api/v1/connect/calls/1763600000.101/stream'],
        ] as [$method, $path]) {
            self::assertFalse(PlatformReadonlyGuard::allows($method, $path), "$method $path");
        }
    }

    public function testOnlyViewPermissionsRemain(): void
    {
        $kept = PlatformReadPermissions::only([
            'extensions.read',
            'extensions.write',
            'extensions.portal_open',
            'extensions.self.write',
            'cdr.read',
            'cdr.export',
            'ivr.reports',
            'queuecommand.wallboard',
            'queuecommand.operate',
            'asterisk.config.apply',
            'auth.password.change',
            'auth.mfa.write',
            'captainai.platform',
            'captainai.write',
        ]);
        self::assertSame([
            'auth.password.change',
            'captainai.platform',
            'cdr.read',
            'extensions.read',
            'ivr.reports',
            'queuecommand.wallboard',
        ], $kept);
    }

    public function testPublicDemoAlsoClosesChangesToTheSharedAccount(): void
    {
        foreach ([
            ['POST', '/api/v1/auth/password'],
            ['POST', '/api/v1/auth/mfa/enroll/start'],
            ['POST', '/api/v1/auth/mfa/enroll/confirm'],
            ['PUT', '/api/v1/auth/preferences'],
        ] as [$method, $path]) {
            self::assertTrue(PlatformReadonlyGuard::allows($method, $path), "$method $path");
            self::assertFalse(PlatformReadonlyGuard::allows($method, $path, false, true), "demo $method $path");
        }
        self::assertTrue(PlatformReadonlyGuard::allows('GET', '/api/v1/extensions', false, true));
        self::assertTrue(PlatformReadonlyGuard::allows('POST', '/api/v1/tenants/select', false, true));
        self::assertTrue(PlatformReadonlyGuard::allows('POST', '/api/v1/auth/logout', false, true));
    }
}
