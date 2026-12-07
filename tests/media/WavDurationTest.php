<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Media;

use CaptainPbx\CaptainCore\Media\MediaConvert;
use CaptainPbx\CaptainCore\Media\TenantMediaPaths;
use CaptainPbx\CaptainCore\Ops\SystemAgent;
use CaptainPbx\CaptainCore\Ops\SystemAgentResult;
use PHPUnit\Framework\TestCase;

final class WavDurationTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->files = [];
    }

    public function testOddSizedChunkThenData(): void
    {
        $pcm = str_repeat("\0\0", 8000);
        $fmt = pack('v', 1) . pack('v', 1) . pack('V', 8000) . pack('V', 16000) . pack('v', 2) . pack('v', 16);
        $listBody = 'x';
        $body = 'fmt ' . pack('V', strlen($fmt)) . $fmt
            . 'LIST' . pack('V', strlen($listBody)) . $listBody . "\0"
            . 'data' . pack('V', strlen($pcm)) . $pcm;
        $wav = 'RIFF' . pack('V', 4 + strlen($body)) . 'WAVE' . $body;
        self::assertSame(1000, $this->convert()->wavDurationMs($this->write($wav)));
    }

    public function testStreamedDataSizeUsesFileRemainder(): void
    {
        $pcm = str_repeat("\0\0", 4000);
        $fmt = pack('v', 1) . pack('v', 1) . pack('V', 8000) . pack('V', 16000) . pack('v', 2) . pack('v', 16);
        $body = 'fmt ' . pack('V', strlen($fmt)) . $fmt
            . 'data' . pack('V', 0xFFFFFFFF) . $pcm;
        $wav = 'RIFF' . pack('V', 4 + strlen($body)) . 'WAVE' . $body;
        self::assertSame(500, $this->convert()->wavDurationMs($this->write($wav)));
    }

    private function convert(): MediaConvert
    {
        $agent = new class implements SystemAgent {
            public function available(): bool
            {
                return false;
            }

            public function call(string $verb, array $args = []): SystemAgentResult
            {
                return new SystemAgentResult(false, 'off');
            }
        };

        return new MediaConvert($agent, new TenantMediaPaths(), 'test');
    }

    private function write(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wav');
        self::assertNotFalse($path);
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return $path;
    }
}
