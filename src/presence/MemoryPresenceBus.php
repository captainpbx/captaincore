<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

/** In-process bus for PHPUnit. */
final class MemoryPresenceBus implements PresenceBus
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $published = [];

    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    /** @var array<string, array<string, mixed>> */
    private array $tickets = [];

    public function publish(string $tenantId, array $payload): void
    {
        $payload['tenant_id'] = $tenantId;
        $this->published[$tenantId][] = $payload;
        $ext = (string) ($payload['extension_id'] ?? '');
        if ($ext !== '') {
            $this->cache[$tenantId . ':' . $ext] = $payload;
        }
    }

    public function fanout(string $tenantId, array $payload): void
    {
        $payload['tenant_id'] = $tenantId;
        $this->published[$tenantId][] = $payload;
    }

    public function cache(string $tenantId, string $extensionId, array $snapshot): void
    {
        $this->cache[$tenantId . ':' . $extensionId] = $snapshot;
    }

    public function cached(string $tenantId, string $extensionId): ?array
    {
        return $this->cache[$tenantId . ':' . $extensionId] ?? null;
    }

    public function putTicket(string $ticket, array $payload, int $ttlSeconds = 60): void
    {
        $payload['_exp'] = time() + max(15, $ttlSeconds);
        $this->tickets[$ticket] = $payload;
    }

    public function takeTicket(string $ticket): ?array
    {
        $row = $this->tickets[$ticket] ?? null;
        unset($this->tickets[$ticket]);
        if ($row === null || (($row['_exp'] ?? 0) < time())) {
            return null;
        }
        unset($row['_exp']);

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function publishedFor(string $tenantId): array
    {
        return $this->published[$tenantId] ?? [];
    }
}
