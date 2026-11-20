<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Queue;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/**
 * Queue identity for destinations, Command Center, and Reports.
 * Port only - implementer is Queue Management (`queues` module).
 */
interface QueueDirectory
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listQueues(TenantContext $context): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findQueue(TenantContext $context, string $queueId): ?array;
}
