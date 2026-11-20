<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Last calls for the current identity (own-scope applied inside CDR).
 */
interface RecentCallList
{
    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 5): array;
}
