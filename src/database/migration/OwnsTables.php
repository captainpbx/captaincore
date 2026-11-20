<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Migration;

/**
 * Tables this migration created. Used by Module Manager uninstall (drop, then forget).
 */
interface OwnsTables
{
    /**
     * @return list<string>
     */
    public function ownedTables(): array;
}
