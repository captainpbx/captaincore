<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Framework;

use CaptainPbx\CaptainCore\Platform;
use PHPUnit\Framework\TestCase;

final class PlatformTest extends TestCase
{
    public function testProductIdentity(): void
    {
        $platform = new Platform();
        self::assertSame('phase-16', $platform->phase());
        self::assertSame('symfony', $platform->phpFoundation());
        self::assertSame('captain', $platform->runtimeUser());
    }
}
