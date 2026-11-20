<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Security\Identity;

final class EmptyCallRecordScope implements CallRecordScope
{
    public function restrictToOwn(Identity $identity): bool
    {
        return false;
    }

    public function ownNumbers(string $userId): array
    {
        return [];
    }
}
