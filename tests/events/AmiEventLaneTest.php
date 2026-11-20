<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Events;

use CaptainPbx\CaptainCore\Events\AmiEventLane;
use PHPUnit\Framework\TestCase;

final class AmiEventLaneTest extends TestCase
{
    public function testQueueOverflowUserEventUsesQueueStream(): void
    {
        self::assertSame(AmiEventLane::QUEUE, AmiEventLane::of('UserEvent', [
            'UserEvent' => 'CaptainQueueOverflow',
        ]));
        self::assertSame(AmiEventLane::STREAM_QUEUE, AmiEventLane::stream(AmiEventLane::QUEUE));
        self::assertSame(AmiEventLane::CDR, AmiEventLane::of('UserEvent', [
            'UserEvent' => 'CaptainCallStep',
        ]));
        self::assertSame(AmiEventLane::CDR, AmiEventLane::of('UserEvent', [
            'UserEvent' => 'CaptainQos',
        ]));
        self::assertSame(AmiEventLane::QUEUE, AmiEventLane::of('QueueCallerLeave'));
        self::assertSame(AmiEventLane::QUEUE, AmiEventLane::of('QueueMemberPause'));
        self::assertSame(AmiEventLane::HOT, AmiEventLane::of('DeviceStateChange'));
    }
}
