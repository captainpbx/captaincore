<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Mail;

use CaptainPbx\CaptainCore\Mail\MailRoute;
use PHPUnit\Framework\TestCase;

final class MailRouteTest extends TestCase
{
    public function testLoopbackIsLocalMta(): void
    {
        self::assertTrue(MailRoute::isLocalMta('127.0.0.1'));
        self::assertTrue(MailRoute::isLocalMta('localhost'));
        self::assertTrue(MailRoute::isLocalMta(''));
        self::assertFalse(MailRoute::isLocalMta('smtp.example.com'));
    }

    public function testLocalRecipientDomains(): void
    {
        self::assertTrue(MailRoute::isLocalRecipient('root@localhost'));
        self::assertTrue(MailRoute::isLocalRecipient('captain@captainpbx.local'));
        self::assertFalse(MailRoute::isLocalRecipient('user@gmail.com'));
        self::assertFalse(MailRoute::isLocalRecipient('ops@example.com'));
    }

    public function testInternetViaLocalMtaNeedsRelay(): void
    {
        self::assertTrue(MailRoute::requiresProviderRelay(['host' => '127.0.0.1'], 'user@gmail.com'));
        self::assertFalse(MailRoute::requiresProviderRelay(['host' => '127.0.0.1'], 'captain@localhost'));
        self::assertFalse(MailRoute::requiresProviderRelay(['host' => 'smtp.example.com'], 'user@gmail.com'));
    }
}
