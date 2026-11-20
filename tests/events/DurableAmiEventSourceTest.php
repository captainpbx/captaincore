<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Events;

use CaptainPbx\CaptainCore\Events\DurableAmiEventSource;
use CaptainPbx\Tests\Support\ApiTestCase;

final class DurableAmiEventSourceTest extends ApiTestCase
{
    public function testAppendFetchAndDiscard(): void
    {
        $src = static::getContainer()->get(DurableAmiEventSource::class);
        $id1 = $src->append('MessageWaiting', ['Mailbox' => '100@vm-x'], '2026-01-01 00:00:00');
        $id2 = $src->append('MessageWaiting', ['Mailbox' => '101@vm-x'], '2026-01-01 01:00:00');
        self::assertGreaterThan(0, $id1);
        self::assertGreaterThan($id1, $id2);

        $batch = $src->fetchAfter(0, 10);
        self::assertCount(2, $batch);
        self::assertSame('100@vm-x', $batch[0]->headers['Mailbox']);

        $src->discardIngestedBefore($id1, '2026-01-01 00:30:00');
        $after = $src->fetchAfter(0, 10);
        self::assertCount(1, $after);
        self::assertSame('101@vm-x', $after[0]->headers['Mailbox']);
    }
}
