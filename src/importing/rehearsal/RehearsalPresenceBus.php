<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing\Rehearsal;

use CaptainPbx\CaptainCore\Importing\Rehearsal;
use CaptainPbx\CaptainCore\Presence\PresenceBus;

/** Live updates to open screens are held back during a rehearsal. Sign-in tickets are not import work and pass. */
final class RehearsalPresenceBus implements PresenceBus
{
    public function __construct(
        private readonly PresenceBus $inner,
        private readonly Rehearsal $rehearsal,
    ) {
    }

    public function publish(string $tenantId, array $payload): void
    {
        if (!$this->held((string) ($payload['topic'] ?? 'presence'))) {
            $this->inner->publish($tenantId, $payload);
        }
    }

    public function fanout(string $tenantId, array $payload): void
    {
        if (!$this->held((string) ($payload['topic'] ?? 'event'))) {
            $this->inner->fanout($tenantId, $payload);
        }
    }

    public function cache(string $tenantId, string $extensionId, array $snapshot): void
    {
        if (!$this->held('presence_cache')) {
            $this->inner->cache($tenantId, $extensionId, $snapshot);
        }
    }

    public function cached(string $tenantId, string $extensionId): ?array
    {
        return $this->inner->cached($tenantId, $extensionId);
    }

    public function putTicket(string $ticket, array $payload, int $ttlSeconds = 60): void
    {
        $this->inner->putTicket($ticket, $payload, $ttlSeconds);
    }

    public function takeTicket(string $ticket): ?array
    {
        return $this->inner->takeTicket($ticket);
    }

    private function held(string $what): bool
    {
        if (!$this->rehearsal->active()) {
            return false;
        }
        $this->rehearsal->hold('live_updates', $what);

        return true;
    }
}
