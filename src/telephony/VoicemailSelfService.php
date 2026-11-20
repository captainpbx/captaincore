<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Own-mailbox summary for the portal home aggregator.
 */
interface VoicemailSelfService
{
    public function unreadCount(string $userId): int;

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(string $userId, int $limit = 5): array;
}
