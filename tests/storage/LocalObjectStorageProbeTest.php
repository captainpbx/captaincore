<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Storage;

use CaptainPbx\CaptainCore\Storage\ConnectivityProbe;
use CaptainPbx\CaptainCore\Storage\LocalObjectStorage;
use PHPUnit\Framework\TestCase;

final class LocalObjectStorageProbeTest extends TestCase
{
    public function testWriteReadDeleteProbe(): void
    {
        $root = sys_get_temp_dir() . '/captain-vault-probe-' . bin2hex(random_bytes(4));
        $storage = new LocalObjectStorage($root);
        $probe = new ConnectivityProbe();
        $result = $probe->test($storage);
        self::assertTrue($result['ok'], (string) ($result['error'] ?? ''));
        self::assertSame('local', $result['driver']);
    }
}
