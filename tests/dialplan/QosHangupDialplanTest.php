<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Dialplan;

use CaptainPbx\CaptainCore\Dialplan\QosHangupDialplan;
use PHPUnit\Framework\TestCase;

final class QosHangupDialplanTest extends TestCase
{
    public function testFragmentUsesPjsipRtcpOnly(): void
    {
        $frag = QosHangupDialplan::fragment();
        self::assertSame('captain-qos-hangup', $frag->context);
        self::assertStringContainsString('Set(CHANNEL(hangup_handler_push)=captain-qos-hangup,s,1)', QosHangupDialplan::pushApp());
        self::assertStringContainsString('CHANNEL(rtcp,txmes,audio)', $frag->contents);
        self::assertStringContainsString('CHANNEL(rtcp,rxmes,audio)', $frag->contents);
        self::assertStringContainsString('CHANNEL(rtcp,rxploss,audio)', $frag->contents);
        self::assertStringNotContainsString('CHANNEL(rtpqos', $frag->contents);
        self::assertStringNotContainsString('rtcp,lp', $frag->contents);
        self::assertStringContainsString('UserEvent(CaptainQos,', $frag->contents);
        self::assertStringContainsString('Return()', $frag->contents);
        self::assertStringContainsString('0.000000', $frag->contents);
        self::assertStringContainsString('?done)', $frag->contents);
    }
}
