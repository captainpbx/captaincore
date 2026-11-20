<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Events;

use CaptainPbx\CaptainCore\Events\CelRow;
use CaptainPbx\CaptainCore\Events\EventManager;
use CaptainPbx\CaptainCore\Events\InMemoryCelSource;
use CaptainPbx\CaptainCore\Events\MemoryAmiEventBus;
use CaptainPbx\Tests\Support\ApiTestCase;

final class EventIngestTest extends ApiTestCase
{
    public function testCelTailWritesDomainEventsAndIgnoresUntaggedRows(): void
    {
        $this->createPlatformAdmin();
        $login = $this->login('admin', 'correct-horse-battery');
        $csrf = (string) $login['csrf'];
        $t = $this->api('POST', '/api/v1/tenants', ['name' => 'Demo', 'slug' => 'cel'], [], $csrf);
        $tid = (string) $t['tenant']['id'];
        $csrf = (string) $t['csrf'];
        $this->api('POST', '/api/v1/tenants/select', ['tenant_id' => $tid], [], $csrf);

        $source = static::getContainer()->get(InMemoryCelSource::class);
        $source->push(new CelRow(1, 'CHAN_START', 'u1', 'u1', '1001', '1002', 'PJSIP/cel-1001', $tid, '2026-08-28 12:00:00', []));
        $source->push(new CelRow(2, 'ANSWER', 'u1', 'u1', '1001', '1002', 'PJSIP/cel-1001', $tid, '2026-08-28 12:00:01', []));
        $source->push(new CelRow(3, 'HANGUP', 'u1', 'u1', '1001', '1002', 'PJSIP/cel-1001', $tid, '2026-08-28 12:00:10', []));
        $source->push(new CelRow(4, 'HANGUP', 'x', 'x', '1001', '1002', 'PJSIP/other', 'not-a-ulid', '2026-08-28 12:00:11', []));

        $result = static::getContainer()->get(EventManager::class)->runOnce();
        self::assertSame(4, $result['processed']);
        self::assertSame(0, $result['lag']);

        $events = $this->api('GET', '/api/v1/cdr/events');
        self::assertNotEmpty($events['events']);
        foreach ($events['events'] as $event) {
            self::assertSame($tid, $event['tenant_id']);
        }
    }

    public function testAmiCelBusWritesCdrAndMessageWaitingDoesNot(): void
    {
        $this->createPlatformAdmin();
        $login = $this->login('admin', 'correct-horse-battery');
        $csrf = (string) $login['csrf'];
        $t = $this->api('POST', '/api/v1/tenants', ['name' => 'AmiCo', 'slug' => 'ami-co'], [], $csrf);
        $tid = (string) $t['tenant']['id'];
        $csrf = (string) $t['csrf'];
        $this->api('POST', '/api/v1/tenants/select', ['tenant_id' => $tid], [], $csrf);

        $bus = static::getContainer()->get(MemoryAmiEventBus::class);
        $bus->publish('CEL', [
            'EventName' => 'CHAN_START',
            'AccountCode' => $tid,
            'UniqueID' => 'ami-1',
            'LinkedID' => 'ami-1',
            'CallerIDnum' => '1001',
            'Exten' => '1002',
            'Channel' => 'PJSIP/ami-1001',
            'EventTime' => '2026-08-28 12:00:00',
        ], '2026-08-28 12:00:00');
        $bus->publish('CEL', [
            'EventName' => 'HANGUP',
            'AccountCode' => $tid,
            'UniqueID' => 'ami-1',
            'LinkedID' => 'ami-1',
            'CallerIDnum' => '1001',
            'Exten' => '1002',
            'Channel' => 'PJSIP/ami-1001',
            'EventTime' => '2026-08-28 12:00:10',
        ], '2026-08-28 12:00:10');
        $bus->publish('MessageWaiting', [
            'Mailbox' => '100@vm-ami-co',
            'Waiting' => 'yes',
            'New' => '1',
        ], '2026-08-28 12:00:11');

        $result = static::getContainer()->get(EventManager::class)->runOnce();
        self::assertSame(3, $result['ami_processed']);
        self::assertSame(0, $result['ami_lag']);

        $events = $this->api('GET', '/api/v1/cdr/events');
        self::assertNotEmpty($events['events']);
        foreach ($events['events'] as $event) {
            self::assertSame($tid, $event['tenant_id']);
            self::assertStringStartsWith('call.', (string) $event['type']);
        }
    }

    public function testAmiUserEventAndTransferWriteCdrFlow(): void
    {
        $this->createPlatformAdmin();
        $login = $this->login('admin', 'correct-horse-battery');
        $csrf = (string) $login['csrf'];
        $t = $this->api('POST', '/api/v1/tenants', ['name' => 'FlowCo', 'slug' => 'flow-co'], [], $csrf);
        $tid = (string) $t['tenant']['id'];
        $csrf = (string) $t['csrf'];
        $this->api('POST', '/api/v1/tenants/select', ['tenant_id' => $tid], [], $csrf);

        $bus = static::getContainer()->get(MemoryAmiEventBus::class);
        $bus->publish('CEL', [
            'EventName' => 'CHAN_START',
            'AccountCode' => $tid,
            'UniqueID' => 'xfer-1',
            'LinkedID' => 'xfer-1',
            'CallerIDnum' => '1001',
            'Exten' => '1002',
            'Channel' => 'PJSIP/flow-1001',
            'EventTime' => '2026-08-28 13:00:00',
        ], '2026-08-28 13:00:00');
        $bus->publish('UserEvent', [
            'UserEvent' => 'CaptainCallStep',
            'Kind' => 'ringgroup',
            'Name' => 'Sales',
            'Exten' => '600',
            'Tenant' => 'flow-co',
            'Linkedid' => 'xfer-1',
            'Uniqueid' => 'xfer-1',
            'Caller' => '1001',
        ], '2026-08-28 13:00:01');
        $bus->publish('BlindTransfer', [
            'AccountCode' => $tid,
            'Uniqueid' => 'xfer-1',
            'Linkedid' => 'xfer-1',
            'Extension' => '1003',
            'Context' => 'tenant-flow-co-transfer',
            'CallerIDNum' => '1001',
            'TransfererChannel' => 'PJSIP/flow-1001',
        ], '2026-08-28 13:00:05');
        $bus->publish('CEL', [
            'EventName' => 'DTMF',
            'AccountCode' => $tid,
            'UniqueID' => 'xfer-1',
            'LinkedID' => 'xfer-1',
            'CallerIDnum' => '1001',
            'Exten' => '1002',
            'Channel' => 'PJSIP/flow-1001',
            'Extra' => '5',
            'EventTime' => '2026-08-28 13:00:06',
        ], '2026-08-28 13:00:06');

        static::getContainer()->get(EventManager::class)->runOnce();

        $list = $this->api('GET', '/api/v1/cdr/calls');
        self::assertSame(1, $list['total']);
        $flow = $this->api('GET', '/api/v1/cdr/calls/' . $list['items'][0]['id'] . '/flow');
        $types = array_column($flow['steps'], 'type');
        self::assertContains('call.started', $types);
        self::assertContains('call.ringgroup', $types);
        self::assertContains('call.blind_transfer', $types);
        self::assertContains('call.dtmf', $types);
        $labels = array_column($flow['steps'], 'label');
        self::assertContains('Ring group · Sales', $labels);
        self::assertContains('Blind transfer · 1003', $labels);
        self::assertContains('DTMF · 5', $labels);
        self::assertSame('originator', $flow['steps'][0]['role'] ?? '');
    }
}
