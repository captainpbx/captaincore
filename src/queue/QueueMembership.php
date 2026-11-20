<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Queue;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/**
 * Static and dynamic agent membership. Actions use the AMI action socket, then MariaDB.
 * Port only - implementer is Queue Management (`queues` module).
 */
interface QueueMembership
{
    /**
     * @return list<array<string, mixed>>
     */
    public function members(TenantContext $context, string $queueId): array;

    /**
     * Extension linked to the signed-in user. Never trust a browser-supplied user id.
     */
    public function extensionIdForUser(TenantContext $context, string $identityId): ?string;

    /**
     * Portal desk for one extension on each queue it belongs to.
     *
     * @return list<array{queue_id: string, desk: 'agent'|'supervisor'|'both'}>
     */
    public function desksForExtension(TenantContext $context, string $extensionId): array;

    public function login(TenantContext $context, string $queueId, string $extensionId): void;

    public function logout(TenantContext $context, string $queueId, string $extensionId): void;

    public function pause(TenantContext $context, string $queueId, string $extensionId, string $reasonCode): void;

    public function unpause(TenantContext $context, string $queueId, string $extensionId): void;

    public function setPenalty(TenantContext $context, string $queueId, string $extensionId, int $penalty): void;
}
