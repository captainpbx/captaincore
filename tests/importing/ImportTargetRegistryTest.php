<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Importing;

use CaptainPbx\CaptainCore\Importing\ImportMediaTargetRegistry;
use CaptainPbx\CaptainCore\Importing\ImportTargetRegistry;
use PHPUnit\Framework\TestCase;

final class ImportTargetRegistryTest extends TestCase
{
    public function testOrdersByDependsOn(): void
    {
        $device = new InMemoryImportTarget('device', ['extension']);
        $person = new InMemoryImportTarget('person');
        $extension = new InMemoryImportTarget('extension', ['person']);
        $registry = new ImportTargetRegistry([$device, $person, $extension]);
        $kinds = array_map(static fn ($t) => $t->kind(), $registry->ordered());
        self::assertSame(['person', 'extension', 'device'], $kinds);
    }

    public function testDuplicateKindRejected(): void
    {
        $this->expectException(\LogicException::class);
        new ImportTargetRegistry([
            new InMemoryImportTarget('team'),
            new InMemoryImportTarget('team'),
        ]);
    }

    public function testCycleRejected(): void
    {
        $this->expectException(\LogicException::class);
        $a = new InMemoryImportTarget('a', ['b']);
        $b = new InMemoryImportTarget('b', ['a']);
        $registry = new ImportTargetRegistry([$a, $b]);
        $registry->ordered();
    }

    public function testUnknownKind(): void
    {
        $registry = new ImportTargetRegistry([new InMemoryImportTarget('team')]);
        self::assertTrue($registry->has('team'));
        self::assertFalse($registry->has('queue'));
        self::assertNull($registry->get('queue'));
        $this->expectException(\InvalidArgumentException::class);
        $registry->require('queue');
    }

    public function testMediaRegistry(): void
    {
        $registry = new ImportMediaTargetRegistry([]);
        self::assertFalse($registry->has('recording'));
        self::assertSame([], $registry->kinds());
    }
}
