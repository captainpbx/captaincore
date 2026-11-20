<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use CaptainPbx\CaptainCore\Ops\StackServiceCatalog;
use PHPUnit\Framework\TestCase;

final class StackServiceCatalogTest extends TestCase
{
    public function testResolvesFriendlyAliases(): void
    {
        $c = new StackServiceCatalog();
        self::assertSame('captain-jobs', $c->resolve('worker')['unit'] ?? null);
        self::assertSame('php8.4-fpm', $c->resolve('php')['unit'] ?? null);
        self::assertSame('mariadb', $c->resolve('db')['unit'] ?? null);
        self::assertSame('asterisk', $c->resolve('voice')['unit'] ?? null);
        self::assertSame('nginx', $c->resolve('nginx')['id'] ?? null);
    }

    public function testBulkStopSkipsSystemAgent(): void
    {
        $c = new StackServiceCatalog();
        $ids = array_map(static fn (array $r): string => $r['id'], $c->forBulk('stop'));
        self::assertNotContains('system-agent', $ids);
        self::assertContains('jobs', $ids);
        $restartIds = array_map(static fn (array $r): string => $r['id'], $c->forBulk('restart'));
        self::assertContains('system-agent', $restartIds);
    }

    public function testServiceDefinitionsCarryLogSource(): void
    {
        $c = new StackServiceCatalog();
        self::assertSame('voice', $c->resolve('asterisk')['log_source'] ?? null);
        self::assertSame('agent', $c->resolve('system-agent')['log_source'] ?? null);
        self::assertSame('mail', $c->resolve('postfix')['log_source'] ?? null);
    }
}
