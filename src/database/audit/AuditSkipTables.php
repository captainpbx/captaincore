<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Audit;

/**
 * Tables a module keeps its own permanent history for (or that change too often to audit row by row).
 * The audit log leaves them out.
 */
interface AuditSkipTables
{
    /** @return list<string> */
    public function auditSkipTables(): array;
}
