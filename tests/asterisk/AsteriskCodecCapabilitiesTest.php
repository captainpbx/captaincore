<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Asterisk;

use CaptainPbx\CaptainCore\Asterisk\AsteriskCodecCapabilities;
use PHPUnit\Framework\TestCase;

final class AsteriskCodecCapabilitiesTest extends TestCase
{
    public function testStripsOpusWhenTranscoderMissing(): void
    {
        $caps = new AsteriskCodecCapabilities('/tmp/captain-no-asterisk-modules-' . getmypid());
        self::assertFalse($caps->hasOpusTranscoder());
        self::assertSame('ulaw,alaw', $caps->webrtcAllowList('opus,ulaw,alaw'));
        self::assertSame('ulaw,alaw', $caps->webrtcAllowList('opus'));
    }

    public function testKeepsOpusWhenModulePresent(): void
    {
        $dir = sys_get_temp_dir() . '/captain-opus-mod-' . bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        try {
            file_put_contents($dir . '/codec_opus.so', '');
            $caps = new AsteriskCodecCapabilities($dir);
            self::assertTrue($caps->hasOpusTranscoder());
            self::assertSame('opus,ulaw,alaw', $caps->webrtcAllowList('opus,ulaw,alaw'));
        } finally {
            @unlink($dir . '/codec_opus.so');
            @rmdir($dir);
        }
    }

    public function testDesiredCodecsKeepOpusIntent(): void
    {
        self::assertSame('opus,ulaw,alaw', AsteriskCodecCapabilities::webrtcDesiredCodecs());
    }
}
