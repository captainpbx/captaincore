<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

final class EmptyVoicemailSelfService implements VoicemailSelfService
{
    public function unreadCount(string $userId): int
    {
        return 0;
    }

    public function recent(string $userId, int $limit = 5): array
    {
        return [];
    }
}
