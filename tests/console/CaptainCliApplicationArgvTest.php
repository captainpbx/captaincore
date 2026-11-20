<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Console;

use CaptainPbx\CaptainCore\Console\CaptainCliApplication;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

final class CaptainCliApplicationArgvTest extends TestCase
{
    public function testNormalizeFriendlyModuleAction(): void
    {
        $app = $this->application();

        self::assertSame(
            ['captain', 'captain:modules:list'],
            $app->normalizeArgv(['captain', 'modules', 'list']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:status'],
            $app->normalizeArgv(['captain', 'captainshield', 'status']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:status'],
            $app->normalizeArgv(['captain', 'shield', 'status']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:lookup', '203.0.113.10'],
            $app->normalizeArgv(['captain', 'shield', 'lookup', '203.0.113.10']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:status'],
            $app->normalizeArgv(['captain', 'shield:status']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:lookup', '203.0.113.10'],
            $app->normalizeArgv(['captain', 'captainshield', 'lookup', '203.0.113.10']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:ban', '203.0.113.10', '--hours=6'],
            $app->normalizeArgv(['captain', 'captainshield', 'ban', '203.0.113.10', '--hours=6']),
        );
        self::assertSame(
            ['captain', 'captain:auth:create-platform-admin', '--username=a'],
            $app->normalizeArgv(['captain', 'auth', 'create-platform-admin', '--username=a']),
        );
    }

    public function testNormalizeCanonicalAndShortColon(): void
    {
        $app = $this->application();

        self::assertSame(
            ['captain', 'captain:modules:list'],
            $app->normalizeArgv(['captain', 'captain:modules:list']),
        );
        self::assertSame(
            ['captain', 'captain:captainshield:status'],
            $app->normalizeArgv(['captain', 'captainshield:status']),
        );
    }

    public function testNormalizeGroupDefaultList(): void
    {
        $app = $this->application();

        self::assertSame(
            ['captain', 'captain:modules:list'],
            $app->normalizeArgv(['captain', 'modules']),
        );
    }

    public function testNormalizeConsolePassthrough(): void
    {
        $app = $this->application();

        self::assertSame(
            ['captain', 'about'],
            $app->normalizeArgv(['captain', 'console', 'about']),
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
    }

    public function testNormalizeSymfonyListBuiltin(): void
    {
        $app = $this->application();

        self::assertSame(
            ['captain', 'list', 'captain'],
            $app->normalizeArgv(['captain', 'list', 'captain']),
        );
    }

    private function application(): CaptainCliApplication
    {
        $kernel = $this->createMock(KernelInterface::class);

        return new CaptainCliApplication($kernel);
    }
}
