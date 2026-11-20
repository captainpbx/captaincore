<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Presence;

use CaptainPbx\CaptainCore\Asterisk\FakeAmiClient;
use CaptainPbx\CaptainCore\Presence\AmiPresenceTelephony;
use PHPUnit\Framework\TestCase;

final class AmiPresenceTelephonyTest extends TestCase
{
    public function testMapsPortalStatesSoBlfAggregateBeatsIdlePjsip(): void
    {
        $ami = new FakeAmiClient();
        $tel = new AmiPresenceTelephony($ami);

        $tel->publishDeviceState('acme', '1001', 'available');
        $tel->publishDeviceState('acme', '1001', 'away');
        $tel->publishDeviceState('acme', '1001', 'busy');
        $tel->publishDeviceState('acme', '1001', 'dnd');
        $tel->publishDeviceState('acme', '1001', 'offline');
        $tel->publishDeviceState('acme', '1001', 'unknown-falls-back');

        $states = array_column($ami->deviceStates, 'state');
        self::assertSame(
            ['NOT_INUSE', 'ONHOLD', 'BUSY', 'INUSE', 'ONHOLD', 'NOT_INUSE'],
            $states,
        );
        foreach ($ami->deviceStates as $row) {
            self::assertSame('Custom:captain-pres-acme-1001', $row['device']);
        }
    }
}
