<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use CaptainPbx\CaptainCore\Ops\StackLogCatalog;
use PHPUnit\Framework\TestCase;

final class StackLogCatalogTest extends TestCase
{
    public function testAllSourceIncludesWebJobsAndVoice(): void
    {
        $catalog = new StackLogCatalog();
        $units = $catalog->units('all');
        self::assertContains('nginx', $units);
        self::assertContains('php8.4-fpm', $units);
        self::assertContains('captain-jobs', $units);
        self::assertContains('asterisk', $units);
        self::assertContains('mariadb', $units);
    }

    public function testUnknownSourceFallsBackToAll(): void
    {
        $catalog = new StackLogCatalog();
        self::assertSame($catalog->units('all'), $catalog->units('nope'));
    }

    public function testAuthSourceIsWebFacing(): void
    {
        $catalog = new StackLogCatalog();
        self::assertSame(['nginx', 'php8.4-fpm'], $catalog->units('auth'));
        self::assertContains('/var/log/nginx/access.log', $catalog->files('auth'));
        self::assertContains('/var/log/captainpbx/php-fpm.log', $catalog->files('auth'));
    }

    public function testJournalctlFollowArgv(): void
    {
        $catalog = new StackLogCatalog();
        $argv = $catalog->journalctlArgv(['nginx', 'php8.4-fpm'], 50, true, '1h');
        self::assertSame('journalctl', $argv[0]);
        self::assertContains('-f', $argv);
        self::assertContains('nginx', $argv);
        self::assertContains('--since', $argv);
        self::assertContains('1h', $argv);
    }

    public function testFollowWithoutFilesIsJournalctl(): void
    {
        $catalog = new StackLogCatalog();
        $argv = $catalog->followArgv(['nginx'], [], 20, null);
        self::assertSame('journalctl', $argv[0]);
        self::assertContains('-f', $argv);
    }

    public function testMailAndAgentSources(): void
    {
        $catalog = new StackLogCatalog();
        self::assertSame(['postfix'], $catalog->units('mail'));
        self::assertSame(['captain-system-agent'], $catalog->units('agent'));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testReadableFilesSkipsOpenBasedirBlockedPaths(): void
    {
        $catalog = new StackLogCatalog();
        // Match appliance FPM pool: nginx logs are outside the jail. The checkout itself stays
        // inside it so PHPUnit can still load its own classes on a dev box.
        ini_set(
            'open_basedir',
            dirname(__DIR__, 2) . ':/opt/captainpbx:/var/lib/captainpbx:/var/log/captainpbx:/run/captainpbx:/tmp:/dev:/proc',
        );
        $readable = $catalog->readableFiles('web');
        foreach ($readable as $path) {
            self::assertStringNotContainsString('/var/log/nginx/', $path);
        }
        self::assertContains('/var/log/nginx/error.log', $catalog->files('web'));
    }
}
