<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

interface ImportTarget
{
    public function kind(): string;

    /** @return list<string> */
    public function dependsOn(): array;

    /** @param array<string, mixed> $record */
    public function naturalKey(array $record): string;

    public function findExisting(TenantContext $tenant, string $naturalKey): ?ImportExisting;

    /**
     * Dry run. Must not write.
     *
     * @param array<string, mixed> $record
     * @return list<ImportIssue>
     */
    public function validate(TenantContext $tenant, array $record, ImportRefs $refs): array;

    /**
     * @param array<string, mixed> $record
     */
    public function upsert(TenantContext $tenant, array $record, ImportMode $mode, ImportRefs $refs): ImportOutcome;

    /** @return array<string, mixed> */
    public function snapshot(TenantContext $tenant, string $id): array;

    /** @param array<string, mixed> $snapshot */
    public function restore(TenantContext $tenant, string $id, array $snapshot): void;

    public function remove(TenantContext $tenant, string $id): void;

    public function finish(TenantContext $tenant): void;
}
