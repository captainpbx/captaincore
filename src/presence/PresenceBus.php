<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

/** Per-tenant presence fan-out. Never a global channel. */
interface PresenceBus
{
    /**
     * @param array<string, mixed> $payload Must include tenant_id + extension_id
     */
    public function publish(string $tenantId, array $payload): void;

    /**
     * Publish a realtime portal event without writing the presence cache key.
     * Used for voicemail / queue topics on the same tenant channel.
     *
     * @param array<string, mixed> $payload Must include topic + tenant_id; extension_id when targeted
     */
    public function fanout(string $tenantId, array $payload): void;

    /**
     * @param array<string, mixed> $snapshot
     */
    public function cache(string $tenantId, string $extensionId, array $snapshot): void;

    /**
     * @return array<string, mixed>|null
     */
    public function cached(string $tenantId, string $extensionId): ?array;

    /**
     * @param array<string, mixed> $payload
     */
    public function putTicket(string $ticket, array $payload, int $ttlSeconds = 60): void;

    /**
     * @return array<string, mixed>|null
     */
    public function takeTicket(string $ticket): ?array;
}
