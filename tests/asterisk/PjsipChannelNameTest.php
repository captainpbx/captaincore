<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Asterisk;

use CaptainPbx\CaptainCore\Asterisk\PjsipChannelName;
use PHPUnit\Framework\TestCase;

final class PjsipChannelNameTest extends TestCase
{
    public function testParsesTrunkAndExtensionChannels(): void
    {
        self::assertSame('trunk-acme-01hjkabcde', PjsipChannelName::endpoint('PJSIP/trunk-acme-01hjkabcde-0000001a'));
        self::assertSame('1001@acme.sip.example.com', PjsipChannelName::endpoint('PJSIP/1001@acme.sip.example.com-00abcdef'));
        self::assertNull(PjsipChannelName::endpoint('Local/1001@from-internal'));
        self::assertNull(PjsipChannelName::endpoint('PJSIP/trunk-acme'));
    }
}
