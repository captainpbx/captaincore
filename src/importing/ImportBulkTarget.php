<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/**
 * A module that takes very large imports (years of call history) in batches instead of one row at a time. Rows
 * carry the import job that wrote them, so undo removes them in one go and nothing is listed row by row.
 */
interface ImportBulkTarget
{
    public function kind(): string;

    /**
     * @param list<array<string, mixed>> $records
     * @return int Rows written; rows already present are skipped.
     */
    public function writeBatch(TenantContext $tenant, array $records, string $jobId, ImportRefs $refs): int;

    /** Remove every row this import job wrote. */
    public function removeImported(TenantContext $tenant, string $jobId): int;

    /** Rows this import job wrote and that are still here. */
    public function countImported(TenantContext $tenant, string $jobId): int;

    /** Rebuild anything derived from the rows (reports, totals) after a run. */
    public function finish(TenantContext $tenant): void;
}
