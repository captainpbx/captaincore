<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Ulid;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TenantContextTest extends TestCase
{
    public function testSystemHasNoTenantId(): void
    {
        $ctx = TenantContext::system();
        self::assertTrue($ctx->isSystem());
        self::assertFalse($ctx->isTenant());
        self::assertNull($ctx->tenantIdOrNull());
        $this->expectException(InvalidArgumentException::class);
        $ctx->tenantId();
    }

    public function testTenantRequiresUlid(): void
    {
        $id = Ulid::generate();
        $ctx = TenantContext::forTenant($id);
        self::assertTrue($ctx->isTenant());
        self::assertSame($id, $ctx->tenantId());
    }
}
