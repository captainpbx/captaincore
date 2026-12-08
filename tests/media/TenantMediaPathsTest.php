<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Media;

use CaptainPbx\CaptainCore\Media\TenantMediaPaths;
use PHPUnit\Framework\TestCase;

final class TenantMediaPathsTest extends TestCase
{
    public function testSystemDesiredFileStaysUnderDataRoot(): void
    {
        $prev = getenv('CAPTAIN_DATADIR');
        putenv('CAPTAIN_DATADIR=/var/lib/captainpbx');
        $_ENV['CAPTAIN_DATADIR'] = '/var/lib/captainpbx';
        try {
            $paths = new TenantMediaPaths();
            self::assertSame('/var/lib/captainpbx', $paths->dataRoot());
            self::assertSame('/var/lib/captainpbx/system/desired/webrtc.json', $paths->systemDesiredFile('webrtc.json'));
            self::assertSame('/var/lib/captainpbx/system/desired/network.json', $paths->systemDesiredFile('../network.json'));
        } finally {
            if (is_string($prev) && $prev !== '') {
                putenv('CAPTAIN_DATADIR=' . $prev);
                $_ENV['CAPTAIN_DATADIR'] = $prev;
            } else {
                putenv('CAPTAIN_DATADIR');
                unset($_ENV['CAPTAIN_DATADIR']);
            }
        }
    }

    public function testAllowAsteriskPlaybackOpensPromptPath(): void
    {
        $root = sys_get_temp_dir() . '/captain-media-' . bin2hex(random_bytes(4));
        $prev = getenv('CAPTAIN_DATADIR');
        putenv('CAPTAIN_DATADIR=' . $root);
        $_ENV['CAPTAIN_DATADIR'] = $root;
        try {
            mkdir($root . '/tenants/t1/prompts/p1', 0750, true);
            $file = $root . '/tenants/t1/prompts/p1/prompt.wav';
            file_put_contents($file, 'x');
            chmod($file, 0640);
            chmod($root . '/tenants', 0750);
            $paths = new TenantMediaPaths();
            file_put_contents($root . '/tenants/t1/prompts/p1/prompt.sln16', 'old');
            $paths->allowAsteriskPlayback($file);
            self::assertSame(0644, fileperms($file) & 0777);
            self::assertSame(0751, fileperms($root . '/tenants/t1/prompts/p1') & 0777);
            self::assertSame(0751, fileperms($root . '/tenants') & 0777);
            self::assertFileExists($root . '/tenants/t1/prompts/p1/prompt.sln16');
            $paths->dropPlaybackSidecars($file);
            self::assertFileExists($file);
            self::assertFileDoesNotExist($root . '/tenants/t1/prompts/p1/prompt.sln16');
        } finally {
            if (is_string($prev) && $prev !== '') {
                putenv('CAPTAIN_DATADIR=' . $prev);
                $_ENV['CAPTAIN_DATADIR'] = $prev;
            } else {
                putenv('CAPTAIN_DATADIR');
                unset($_ENV['CAPTAIN_DATADIR']);
            }
        }
    }

    public function testAllowAsteriskRecordOpensMixMonitorTree(): void
    {
        $root = sys_get_temp_dir() . '/captain-media-' . bin2hex(random_bytes(4));
        $prev = getenv('CAPTAIN_DATADIR');
        putenv('CAPTAIN_DATADIR=' . $root);
        $_ENV['CAPTAIN_DATADIR'] = $root;
        try {
            $month = $root . '/tenants/t1/recordings/2026/09';
            mkdir($month, 0750, true);
            chmod($root . '/tenants', 0750);
            chmod($root . '/tenants/t1', 0750);
            chmod($root . '/tenants/t1/recordings', 0750);
            $paths = new TenantMediaPaths();
            $paths->allowAsteriskRecord($month);
            self::assertSame(0777, fileperms($month) & 0777);
            self::assertSame(0751, fileperms($root . '/tenants/t1') & 0777);
        } finally {
            if (is_string($prev) && $prev !== '') {
                putenv('CAPTAIN_DATADIR=' . $prev);
                $_ENV['CAPTAIN_DATADIR'] = $prev;
            } else {
                putenv('CAPTAIN_DATADIR');
                unset($_ENV['CAPTAIN_DATADIR']);
            }
        }
    }

    public function testAllowAsteriskMohDirIsListable(): void
    {
        $root = sys_get_temp_dir() . '/captain-media-' . bin2hex(random_bytes(4));
        $prev = getenv('CAPTAIN_DATADIR');
        putenv('CAPTAIN_DATADIR=' . $root);
        $_ENV['CAPTAIN_DATADIR'] = $root;
        try {
            $dir = $root . '/tenants/t1/moh/c1';
            mkdir($dir, 0750, true);
            $file = $dir . '/hold.wav';
            file_put_contents($file, 'x');
            chmod($file, 0640);
            chmod($root . '/tenants', 0750);
            $paths = new TenantMediaPaths();
            $paths->allowAsteriskMohDir($dir);
            self::assertSame(0755, fileperms($dir) & 0777);
            self::assertSame(0644, fileperms($file) & 0777);
            self::assertSame(0751, fileperms($root . '/tenants') & 0777);
        } finally {
            if (is_string($prev) && $prev !== '') {
                putenv('CAPTAIN_DATADIR=' . $prev);
                $_ENV['CAPTAIN_DATADIR'] = $prev;
            } else {
                putenv('CAPTAIN_DATADIR');
                unset($_ENV['CAPTAIN_DATADIR']);
            }
        }
    }
}
