<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Queue;

/**
 * Latest-wins queue snapshot. Live UI reads this, never the fact tables on a timer.
 * Port only - Redis/memory implementers live in the queues module.
 */
interface QueueLiveState
{
    /**
     * @param array<string, mixed> $snapshot
     */
    public function put(string $tenantId, string $queueId, array $snapshot): void;

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $tenantId, string $queueId): ?array;
}
