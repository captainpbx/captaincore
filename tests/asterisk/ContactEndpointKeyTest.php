<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Asterisk;

use CaptainPbx\CaptainCore\Asterisk\AmiFrame;
use CaptainPbx\CaptainCore\Asterisk\ContactEndpointKey;
use CaptainPbx\CaptainCore\Asterisk\ContactInstanceKey;
use PHPUnit\Framework\TestCase;

final class ContactEndpointKeyTest extends TestCase
{
    public function testPrefersEndpointOverObjectNameHash(): void
    {
        self::assertSame(
            '1002@test1.sip.example.com',
            ContactEndpointKey::resolve(
                '',
                '1002@test1.sip.example.com',
                '',
                '1002@test1.sip.example.com;@20cb88aa86',
            ),
        );
    }

    public function testStripsHashFromObjectNameFallback(): void
    {
        self::assertSame(
            '1002@test1.sip.example.com',
            ContactEndpointKey::fromObjectName('1002@test1.sip.example.com;@20cb88aa86'),
        );
        self::assertSame(
            '1002@test1.sip.example.com',
            ContactEndpointKey::fromObjectName('1002@test1.sip.example.com/sip:1002@192.168.1.10:5060'),
        );
    }

    public function testAmiFrameGetIsCaseInsensitive(): void
    {
        $frame = new AmiFrame([
            'Event' => 'ContactList',
            'Uri' => 'sip:1002@192.168.1.10:5060',
            'ViaAddr' => '192.168.1.10',
            'UserAgent' => 'Linphone',
            'Endpoint' => '1002@test1.sip.example.com',
        ]);
        self::assertSame('sip:1002@192.168.1.10:5060', $frame->get('URI'));
        self::assertSame('192.168.1.10', $frame->get('viaaddr'));
        self::assertSame('Linphone', $frame->get('useragent'));
        self::assertSame('1002@test1.sip.example.com', $frame->get('Endpoint'));
    }

    public function testContactInstanceKeyPrefersHash(): void
    {
        self::assertSame('h:20cb88aa86', ContactInstanceKey::fromContact([
            'hash' => '20cb88aa86',
            'uri' => 'sip:1002@1.2.3.4',
        ]));
        self::assertSame('20cb88aa86', ContactInstanceKey::hashFromObjectName('1002@x;@20cb88aa86'));
        self::assertSame('u:' . md5('sip:a@1.2.3.4'), ContactInstanceKey::fromContact([
            'uri' => 'sip:a@1.2.3.4',
        ]));
    }
}
