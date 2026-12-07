<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Importing;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Importing\ImportExisting;
use CaptainPbx\CaptainCore\Importing\ImportIssue;
use CaptainPbx\CaptainCore\Importing\ImportMode;
use CaptainPbx\CaptainCore\Importing\ImportOutcome;
use CaptainPbx\CaptainCore\Importing\ImportRefs;
use CaptainPbx\CaptainCore\Importing\ImportTarget;

final class InMemoryImportTarget implements ImportTarget
{
    /** @var array<string, array<string, array<string, mixed>>> */
    private array $rows = [];

    /** @var list<string> */
    public array $finishTenants = [];

    public int $validateCalls = 0;

    /**
     * @param list<string> $dependsOn
     */
    public function __construct(
        private readonly string $kindName,
        private readonly array $dependsOn = [],
        private readonly string $keyField = 'name',
    ) {
    }

    public function kind(): string
    {
        return $this->kindName;
    }

    public function dependsOn(): array
    {
        return $this->dependsOn;
    }

    public function naturalKey(array $record): string
    {
        return (string) ($record[$this->keyField] ?? '');
    }

    public function findExisting(TenantContext $tenant, string $naturalKey): ?ImportExisting
    {
        $bucket = $this->bucket($tenant);
        foreach ($this->rows[$bucket] ?? [] as $id => $row) {
            if ($this->naturalKey($row) === $naturalKey) {
                return new ImportExisting($id, $row);
            }
        }

        return null;
    }

    public function validate(TenantContext $tenant, array $record, ImportRefs $refs): array
    {
        $this->validateCalls++;
        $issues = [];
        if ($this->naturalKey($record) === '') {
            $issues[] = new ImportIssue(ImportIssue::BLOCKER, 'missing_key', $this->keyField);
        }
        if (($record['fail'] ?? false) === true) {
            $issues[] = new ImportIssue(ImportIssue::BLOCKER, 'forced_fail');
        }

        return $issues;
    }

    public function upsert(TenantContext $tenant, array $record, ImportMode $mode, ImportRefs $refs): ImportOutcome
    {
        if ($mode === ImportMode::Skip) {
            $existing = $this->findExisting($tenant, $this->naturalKey($record));

            return new ImportOutcome(ImportOutcome::SKIPPED, $existing->id ?? '');
        }
        $existing = $this->findExisting($tenant, $this->naturalKey($record));
        $bucket = $this->bucket($tenant);
        if ($existing === null) {
            $id = $this->kindName . '-' . bin2hex(random_bytes(4));
            $this->rows[$bucket][$id] = $record;

            return new ImportOutcome(ImportOutcome::CREATED, $id);
        }
        if ($mode === ImportMode::CreateOnly) {
            return new ImportOutcome(ImportOutcome::UNCHANGED, $existing->id);
        }
        $merged = $existing->values;
        if ($mode === ImportMode::MergeEmpty) {
            foreach ($record as $k => $v) {
                if (!isset($merged[$k]) || $merged[$k] === '' || $merged[$k] === null) {
                    $merged[$k] = $v;
                }
            }
        } else {
            $merged = array_merge($merged, $record);
        }
        $unchanged = $merged === $existing->values;
        $this->rows[$bucket][$existing->id] = $merged;

        return new ImportOutcome($unchanged ? ImportOutcome::UNCHANGED : ImportOutcome::UPDATED, $existing->id);
    }

    public function snapshot(TenantContext $tenant, string $id): array
    {
        return $this->rows[$this->bucket($tenant)][$id] ?? [];
    }

    public function restore(TenantContext $tenant, string $id, array $snapshot): void
    {
        $this->rows[$this->bucket($tenant)][$id] = $snapshot;
    }

    public function remove(TenantContext $tenant, string $id): void
    {
        unset($this->rows[$this->bucket($tenant)][$id]);
    }

    public function finish(TenantContext $tenant): void
    {
        $this->finishTenants[] = $tenant->tenantIdOrNull() ?? 'system';
    }

    public function row(TenantContext $tenant, string $id): ?array
    {
        return $this->rows[$this->bucket($tenant)][$id] ?? null;
    }

    private function bucket(TenantContext $tenant): string
    {
        return $tenant->isSystem() ? 'system' : (string) $tenant->tenantId();
    }
}
