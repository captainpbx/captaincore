<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

/**
 * Tells specific users' open portal tabs that something changed for them (WebSocket via
 * portal-events, topic "user.signal"). It carries a signal name and a few ids only, never the data
 * itself: the portal re-reads its current state from the API, so nothing piles up while a tab is
 * closed or disconnected. Best effort: a failed signal never fails the caller.
 */
final class PortalSignal
{
    public function __construct(
        private readonly PresenceBus $bus,
    ) {
    }

    /**
     * @param list<string> $userIds
     * @param array<string, scalar> $data
     */
    public function toUsers(string $tenantId, array $userIds, string $signal, array $data = []): void
    {
        $userIds = array_values(array_unique(array_filter(array_map('strval', $userIds), static fn (string $id): bool => $id !== '')));
        if ($tenantId === '' || $userIds === [] || preg_match('/^[a-z][a-z0-9_.-]{1,60}$/', $signal) !== 1) {
            return;
        }
        try {
            $this->bus->fanout($tenantId, [
                'topic' => 'user.signal',
                'user_ids' => array_slice($userIds, 0, 2000),
                'signal' => $signal,
                'data' => $data,
            ]);
        } catch (\Throwable) {
            // The portal also re-checks on its own; a lost signal only delays the screen.
        }
    }
}
