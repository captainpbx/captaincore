<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Media;

use CaptainPbx\CaptainCore\Media\NullRecordingPolicy;
use CaptainPbx\CaptainCore\Media\RecordingDialplan;
use CaptainPbx\CaptainCore\Media\RecordingPolicy;
use CaptainPbx\CaptainCore\Media\RecordingPolicySnapshot;
use CaptainPbx\CaptainCore\Media\TenantMediaPaths;
use PHPUnit\Framework\TestCase;

final class RecordingDialplanTest extends TestCase
{
    public function testStartAppsMixMonitorAndFeatures(): void
    {
        $dir = sys_get_temp_dir() . '/captain-rd-' . getmypid();
        @mkdir($dir, 0777, true);
        putenv('CAPTAIN_DATADIR=' . $dir);
        $_ENV['CAPTAIN_DATADIR'] = $dir;
        $dp = new RecordingDialplan(new TenantMediaPaths(), new NullRecordingPolicy());
        $apps = $dp->startApps('t1');
        $joined = implode("\n", $apps);
        self::assertStringContainsString('AUDIOHOOK_INHERIT(MixMonitor)=yes', $joined);
        self::assertStringContainsString('Set(__DYNAMIC_FEATURES=pauserec)', $joined);
        self::assertStringContainsString('CHANNEL(linkedid)', $joined);
        self::assertStringContainsString('MixMonitor(', $joined);
        self::assertStringContainsString('${CAPTAIN_RECLID}.wav', $joined);
        self::assertStringContainsString('-in.wav', $joined);
        self::assertStringContainsString('-out.wav', $joined);
        self::assertStringNotContainsString('Playback(beep)', $joined);
    }

    public function testNoticeToneAndSplitChannels(): void
    {
        $dir = sys_get_temp_dir() . '/captain-rd-tone-' . getmypid();
        @mkdir($dir, 0777, true);
        putenv('CAPTAIN_DATADIR=' . $dir);
        $_ENV['CAPTAIN_DATADIR'] = $dir;
        $policy = new class implements RecordingPolicy {
            public function snapshot(string $tenantId): RecordingPolicySnapshot
            {
                return new RecordingPolicySnapshot('tone', null, true);
            }
        };
        $dp = new RecordingDialplan(new TenantMediaPaths(), $policy);
        $apps = $dp->startApps('t1');
        $joined = implode("\n", $apps);
        self::assertStringContainsString('Playback(beep)', $joined);
        self::assertStringContainsString('-in.wav', $joined);
        self::assertStringContainsString('-out.wav', $joined);
    }

    public function testMasterOffBlocksMixMonitor(): void
    {
        $dir = sys_get_temp_dir() . '/captain-rd-off-' . getmypid();
        @mkdir($dir, 0777, true);
        putenv('CAPTAIN_DATADIR=' . $dir);
        $_ENV['CAPTAIN_DATADIR'] = $dir;
        $policy = new class implements RecordingPolicy {
            public function snapshot(string $tenantId): RecordingPolicySnapshot
            {
                return new RecordingPolicySnapshot('off', null, false, 'off');
            }
        };
        $dp = new RecordingDialplan(new TenantMediaPaths(), $policy);
        self::assertSame([], $dp->startApps('t1'));
        self::assertStringContainsString('CAPTAIN_RECORD=never', $dp->emitForPolicy('t1', 'yes'));
        self::assertStringNotContainsString('MixMonitor(', $dp->emitForPolicy('t1', 'yes'));
        self::assertFalse($dp->willStart('t1', 'yes'));
    }

    public function testMasterAlwaysStartsEvenWhenPlaceInherits(): void
    {
        $dir = sys_get_temp_dir() . '/captain-rd-alw-' . getmypid();
        @mkdir($dir, 0777, true);
        putenv('CAPTAIN_DATADIR=' . $dir);
        $_ENV['CAPTAIN_DATADIR'] = $dir;
        $policy = new class implements RecordingPolicy {
            public function snapshot(string $tenantId): RecordingPolicySnapshot
            {
                return new RecordingPolicySnapshot('off', null, false, 'always');
            }
        };
        $dp = new RecordingDialplan(new TenantMediaPaths(), $policy);
        $out = $dp->emitForPolicy('t1', 'inherit');
        self::assertStringContainsString('MixMonitor(', $out);
        self::assertStringContainsString('MIXMONITOR_FILENAME', $out);
        self::assertTrue($dp->willStart('t1', 'no'));
        self::assertSame('', (new RecordingDialplan(new TenantMediaPaths(), new NullRecordingPolicy()))->emitForPolicy('t1', 'inherit'));
    }
}
