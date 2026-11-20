<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Dsn;
use PHPUnit\Framework\TestCase;

final class DsnTest extends TestCase
{
    public function testMysqlPasswordIsRedacted(): void
    {
        $dsn = Dsn::parse('mysql://captain:super-secret@127.0.0.1:3306/captainpbx?charset=utf8mb4');
        self::assertSame('mysql', $dsn->driver);
        self::assertSame('super-secret', $dsn->password);
        self::assertStringNotContainsString('super-secret', $dsn->redacted);
        self::assertStringContainsString('***', $dsn->redacted);
    }

    public function testSqliteMemory(): void
    {
        $dsn = Dsn::parse('sqlite:///:memory:');
        self::assertSame('sqlite', $dsn->driver);
        self::assertSame('sqlite::memory:', $dsn->pdoDsn);
    }

    public function testSqliteAbsoluteFilePath(): void
    {
        $dsn = Dsn::parse('sqlite:////usr/src/captaincore/var/tmp/captainpbx.sqlite');
        self::assertSame('sqlite:/usr/src/captaincore/var/tmp/captainpbx.sqlite', $dsn->pdoDsn);
    }
}
