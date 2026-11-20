<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Security\Identity;

/**
 * Whether CDR lists must be limited to the caller’s own numbers.
 */
interface CallRecordScope
{
    public function restrictToOwn(Identity $identity): bool;

    /**
     * @return list<string>
     */
    public function ownNumbers(string $userId): array;
}
