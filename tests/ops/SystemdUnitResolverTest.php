<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use CaptainPbx\CaptainCore\Ops\SystemdUnitResolver;
use PHPUnit\Framework\TestCase;

final class SystemdUnitResolverTest extends TestCase
{
    public function testPassthroughWhenUnitUnknown(): void
    {
        $r = new SystemdUnitResolver('', static fn (string $unit): bool => false);
        self::assertSame('not-a-real-captain-unit.service', $r->resolve('not-a-real-captain-unit.service'));
        self::assertSame('captain-jobs', $r->resolve('captain-jobs'));
    }

    public function testMapsToLegacyPrefixWhenCatalogUnitMissing(): void
    {
        $exists = static fn (string $unit): bool => in_array($unit, ['legacy-jobs', 'legacy-system-agent'], true);
        $r = new SystemdUnitResolver('legacy', $exists);
        self::assertSame('legacy-jobs', $r->resolve('captain-jobs'));
        self::assertSame('legacy-system-agent', $r->resolve('captain-system-agent'));
    }

    public function testPrefersCatalogUnitWhenBothExist(): void
    {
        $exists = static fn (string $unit): bool => true;
        $r = new SystemdUnitResolver('legacy', $exists);
        self::assertSame('captain-jobs', $r->resolve('captain-jobs'));
    }
}
