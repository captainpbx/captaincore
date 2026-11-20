<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use CaptainPbx\CaptainCore\Ops\StackLogCatalog;
use CaptainPbx\CaptainCore\Ops\StackLogScope;
use CaptainPbx\CaptainCore\Ops\StackServiceCatalog;
use PHPUnit\Framework\TestCase;

final class StackLogScopeTest extends TestCase
{
    public function testServiceResolvesToUnitAndLogSource(): void
    {
        $scope = new StackLogScope(new StackLogCatalog(), new StackServiceCatalog());
        $voice = $scope->resolve('all', 'asterisk');
        self::assertSame('service', $voice['kind']);
        self::assertSame('asterisk', $voice['id']);
        self::assertSame('voice', $voice['log_source']);
        self::assertSame(['asterisk'], $voice['units']);

        $jobs = $scope->resolve(null, 'worker');
        self::assertSame('jobs', $jobs['id']);
        self::assertSame('jobs', $jobs['log_source']);
        self::assertSame(['captain-jobs'], $jobs['units']);
    }

    public function testSourceModeUnchanged(): void
    {
        $scope = new StackLogScope(new StackLogCatalog(), new StackServiceCatalog());
        $web = $scope->resolve('web', null);
        self::assertSame('source', $web['kind']);
        self::assertContains('nginx', $web['units']);
        self::assertContains('php8.4-fpm', $web['units']);
    }

    public function testUnknownServiceThrows(): void
    {
        $scope = new StackLogScope(new StackLogCatalog(), new StackServiceCatalog());
        $this->expectException(\InvalidArgumentException::class);
        $scope->resolve(null, 'not-real');
    }
}
