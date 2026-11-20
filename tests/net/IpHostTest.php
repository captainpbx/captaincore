<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Net;

use CaptainPbx\CaptainCore\Net\IpHost;
use PHPUnit\Framework\TestCase;

final class IpHostTest extends TestCase
{
    public function testStripsIpv4Port(): void
    {
        self::assertSame('223.181.106.244', IpHost::normalize('223.181.106.244:20735'));
        self::assertTrue(IpHost::isPublic('223.181.106.244:20735'));
        self::assertFalse(IpHost::isPrivateOrReserved('223.181.106.244:20735'));
    }

    public function testPrivateLanStaysPrivate(): void
    {
        self::assertSame('192.168.1.2', IpHost::normalize('192.168.1.2'));
        self::assertTrue(IpHost::isPrivateOrReserved('192.168.1.2'));
        self::assertFalse(IpHost::isPublic('192.168.1.2'));
    }

    public function testIpv6BracketPort(): void
    {
        self::assertSame('2001:db8::1', IpHost::normalize('[2001:db8::1]:5060'));
        self::assertSame('2606:4700:4700::1111', IpHost::normalize('[2606:4700:4700::1111]:5060'));
        self::assertTrue(IpHost::isPublic('[2606:4700:4700::1111]:5060'));
    }
}
