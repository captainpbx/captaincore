<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Tenancy;

use CaptainPbx\CaptainCore\Tenancy\TenantResolver;
use PHPUnit\Framework\TestCase;

final class TenantResolverStrategyTest extends TestCase
{
    public function testUsesSessionAndHeader(): void
    {
        self::assertSame('session_and_header', TenantResolver::STRATEGY);
        self::assertSame('X-Captain-Tenant', TenantResolver::HEADER);
    }
}
