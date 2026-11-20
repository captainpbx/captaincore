<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Console;

use CaptainPbx\CaptainCore\Console\CaptainApplication;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

final class CaptainApplicationArgvTest extends TestCase
{
    public function testListModulesAndInstall(): void
    {
        $app = $this->application();
        self::assertSame(
            ['captain', 'captain:modules:list'],
            $app->normalizeArgv(['captain', 'list', 'modules']),
        );
        self::assertSame(
            ['captain', 'captain:modules:install', 'captainshield'],
            $app->normalizeArgv(['captain', 'install', 'captainshield']),
        );
    }

    public function testFriendlyModuleAction(): void
    {
        $app = $this->application();
        self::assertSame(
            ['captain', 'captain:captainshield:status'],
            $app->normalizeArgv(['captain', 'captainshield', 'status']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:status'],
            $app->normalizeArgv(['captain', 'shield', 'status']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:trust', '192.168.1.10'],
            $app->normalizeArgv(['captain', 'shield', 'trust', '192.168.1.10']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:status'],
            $app->normalizeArgv(['captain', 'shield:status']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:list'],
            $app->normalizeArgv(['captain', 'shield']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:trust', '192.168.1.10'],
            $app->normalizeArgv(['captain', 'captainshield', 'trust', '192.168.1.10']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:unban', '203.0.113.10'],
            $app->normalizeArgv(['captain', 'captainshield', 'unban', '203.0.113.10']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:blocked', '--q', '203.0'],
            $app->normalizeArgv(['captain', 'captainshield', 'blocked', '--q', '203.0']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:panic-open'],
            $app->normalizeArgv(['captain', 'captainshield', 'panic-open']),
        );
        self::assertSame(
            ['captain', 'captain:modules:list'],
            $app->normalizeArgv(['captain', 'modules', 'list']),
        );
    }

    public function testCaptainCommandPrefixUnchanged(): void
    {
        $app = $this->application();
        self::assertSame(
            ['captain', 'captain:db:migrate'],
            $app->normalizeArgv(['captain', 'captain:db:migrate']),
        );
    }

    public function testLogsAndPermsDefaults(): void
    {
        $app = $this->application();
        self::assertSame(
            ['captain', 'captain:logs:follow'],
            $app->normalizeArgv(['captain', 'logs']),
        );
        self::assertSame(
            ['captain', 'captain:logs:follow', '--source=auth'],
            $app->normalizeArgv(['captain', 'logs', '--source=auth']),
        );
        self::assertSame(
            ['captain', 'captain:logs:list'],
            $app->normalizeArgv(['captain', 'logs', 'list']),
        );
        self::assertSame(
            ['captain', 'captain:logs:follow', '--source=web'],
            $app->normalizeArgv(['captain', 'logs', 'follow', '--source=web']),
        );
        self::assertSame(
            ['captain', 'captain:perms:check'],
            $app->normalizeArgv(['captain', 'perms']),
        );
        self::assertSame(
            ['captain', 'captain:perms:fix'],
            $app->normalizeArgv(['captain', 'perms', 'fix']),
        );
        self::assertSame(
            ['captain', 'captain:perms:fix'],
            $app->normalizeArgv(['captain', 'chown']),
        );
        self::assertSame(
            ['captain', 'captain:perms:check'],
            $app->normalizeArgv(['captain', 'chown', 'check']),
        );
        self::assertSame(
            ['captain', 'captain:asterisk:seed-ami', '--secret-file=/etc/captainpbx/ami.secret'],
            $app->normalizeArgv(['captain', 'asterisk', 'seed-ami', '--secret-file=/etc/captainpbx/ami.secret']),
        );
    }

    private function application(): CaptainApplication
    {
        $kernel = $this->createMock(KernelInterface::class);

        return new CaptainApplication($kernel);
    }
}
