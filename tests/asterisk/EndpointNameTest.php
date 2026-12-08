<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Asterisk;

use CaptainPbx\CaptainCore\Asterisk\EndpointName;
use PHPUnit\Framework\TestCase;

final class EndpointNameTest extends TestCase
{
    public function testRegisterIdAndAuthUsername(): void
    {
        self::assertSame('1002', EndpointName::authUsername('1002', 1));
        self::assertSame('1002-2', EndpointName::authUsername('1002', 2));
        self::assertSame(
            '1002@test1.sip.example.com',
            EndpointName::registerId('1002', 'test1.sip.example.com'),
        );
        self::assertSame(
            '1002-2@test1.sip.example.com',
            EndpointName::registerId(EndpointName::authUsername('1002', 2), 'Test1.SIP.Example.COM'),
        );
    }

    public function testAuthUserFromEndpointAndDialEscape(): void
    {
        self::assertSame('1002', EndpointName::authUserFromEndpoint('1002@test1.sip.example.com'));
        self::assertSame('legacy-1002-1', EndpointName::authUserFromEndpoint('legacy-1002-1'));
        self::assertSame(
            'PJSIP/1002\@test1.sip.example.com',
            EndpointName::dialPjsip('1002@test1.sip.example.com'),
        );
        self::assertSame(
            '1002\@test1.sip.example.com',
            EndpointName::escapePjsipObject('1002@test1.sip.example.com'),
        );
        self::assertSame(
            'DEVICE_STATE(PJSIP/1002\@test1.sip.example.com)',
            EndpointName::deviceStatePjsip('1002@test1.sip.example.com'),
        );
        self::assertSame(
            'PJSIP/1001\@d.example&PJSIP/1002\@d.example',
            EndpointName::dialPjsipJoin(['1001@d.example', '1002@d.example']),
        );
        self::assertSame(
            '1002_at_test1.sip.example.com-auth',
            EndpointName::authForEndpoint('1002@test1.sip.example.com'),
        );
        self::assertSame('tenant-office-unmatched', EndpointName::unmatched('office'));
        self::assertSame('Custom:captain-pres-office-1001', EndpointName::presenceDevice('office', '1001'));
        self::assertSame(
            'DEVICE_STATE(Custom:captain-pres-office-1001)',
            EndpointName::presenceDeviceState('office', '1001'),
        );
        self::assertSame(
            'Custom:captain-call-office-1001&Custom:captain-pres-office-1001',
            EndpointName::presenceHint('office', '1001', ['1001@office.sip.example.com']),
        );
        self::assertSame(
            'Custom:captain-call-office-1600&Custom:captain-pres-office-1600',
            EndpointName::presenceHint('office', '1600', []),
        );
        self::assertSame('Custom:captain-call-office-1001', EndpointName::callStateDevice('office', '1001'));
        self::assertSame(
            ['slug' => 'office', 'number' => '1001'],
            EndpointName::parseCallStateDevice('Custom:captain-call-office-1001'),
        );
        self::assertSame(
            ['slug' => 'park-lab', 'number' => '1002'],
            EndpointName::parseCallStateDevice('Custom:captain-call-park-lab-1002'),
        );
        self::assertNull(EndpointName::parseCallStateDevice('Custom:captain-pres-office-1001'));
        self::assertSame('tenant-office-callstate', EndpointName::callStateContext('office'));
        self::assertSame('tenant-office-greet-pick', EndpointName::answerGreetPick('office'));
        self::assertSame('tenant-office-greet', EndpointName::answerGreet('office'));
        self::assertSame('tenant-office-greet-agent', EndpointName::answerGreetAgent('office'));
        self::assertSame('tenant-office-callclear', EndpointName::callClearContext('office'));
        self::assertSame('tenant-office-ring-device', EndpointName::ringDevice('office'));
        self::assertSame('tenant-office-queue-agent', EndpointName::queueAgent('office'));
        self::assertSame('hint:1001@tenant-office-hints', EndpointName::queueMemberState('office', '1001'));
        self::assertSame('Custom:captain-qpause-office-1001', EndpointName::queuePauseDevice('office', '1001'));
        self::assertSame('Custom:captain-qlogin-office-1001', EndpointName::queueLoginDevice('office', '1001'));
        self::assertSame(
            'DEVICE_STATE(Custom:captain-qlogin-office-1001)',
            EndpointName::queueLoginDeviceState('office', '1001'),
        );
        self::assertSame('tenant-office-page-out', EndpointName::pageOut('office'));
        self::assertSame('tenant-office-page-aa', EndpointName::pageAutoAnswer('office'));
        self::assertSame('tenant-office-record', EndpointName::record('office'));
        self::assertSame('tenant-office-recin', EndpointName::recordInbound('office'));
        self::assertSame('tenant-office-recout', EndpointName::recordOutbound('office'));
        self::assertSame(
            'Local/1001-2_at_office.sip.example.com@tenant-office-page-out/n',
            EndpointName::pageLocalDial('office', '1001-2@office.sip.example.com'),
        );
        self::assertSame(
            '1001-2_at_office.sip.example.com',
            EndpointName::ringLocalExten('1001-2@office.sip.example.com'),
        );
        self::assertSame(
            'Local/1001-2_at_office.sip.example.com@tenant-office-ring-device/n',
            EndpointName::ringLocalDial('office', '1001-2@office.sip.example.com'),
        );
    }
}
