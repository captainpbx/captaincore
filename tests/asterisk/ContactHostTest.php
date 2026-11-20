<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Asterisk;

use CaptainPbx\CaptainCore\Asterisk\ContactHost;
use PHPUnit\Framework\TestCase;

final class ContactHostTest extends TestCase
{
    public function testPublicContactKeepsMappedPortAndIgnoresLanOrigHost(): void
    {
        $uri = 'sip:1005@223.181.106.244:20735;x-ast-orig-host=192.168.1.2:5060';
        self::assertSame('223.181.106.244:20735', ContactHost::deviceDisplay($uri));
        self::assertSame('223.181.106.244', ContactHost::deviceIp($uri));
    }

    public function testPublicContactWithoutOrigHost(): void
    {
        $uri = 'sip:1005@223.181.106.244:20735';
        self::assertSame('223.181.106.244:20735', ContactHost::deviceDisplay($uri));
        self::assertSame('223.181.106.244', ContactHost::deviceIp($uri));
    }

    public function testLanContact(): void
    {
        $uri = 'sip:1005@192.168.1.2:5060';
        self::assertSame('192.168.1.2:5060', ContactHost::deviceDisplay($uri));
        self::assertSame('192.168.1.2', ContactHost::deviceIp($uri));
    }
}
