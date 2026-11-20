<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/**
 * Helper for module DataPacks that snapshot GLOBAL and/or TENANT tables as JSON.
 */
final class TenantTableDataPack
{
    /**
     * @param list<string> $tenantTables
     * @param list<string> $globalTables
     * @param list<string> $secretColumns stripped unless includeSecrets
     */
    public function __construct(
        private readonly RecordsFactory $factory,
        private readonly Connection $connection,
        private readonly string $packId,
        private readonly string $label,
        private readonly int $priority,
        private readonly array $tenantTables,
        private readonly array $secretColumns = [],
        private readonly array $globalTables = [],
        private readonly ?string $historyColumn = null,
    ) {
    }

    public function id(): string
    {
        return $this->packId;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function priority(): int
    {
        return $this->priority;
    }

    /** @return list<string> */
    public function capabilities(): array
    {
        $caps = [
            DataPackCapability::EXPORT,
            DataPackCapability::IMPORT,
            DataPackCapability::VERIFY,
            DataPackCapability::TENANT_FILTER,
        ];
        if ($this->historyColumn !== null) {
            $caps[] = DataPackCapability::INCREMENTAL;
        }

        return $caps;
    }

    public function estimate(ExportOptions $options): DataPackEstimate
    {
        $rows = 0;
        foreach ($this->globalTables as $table) {
            if (!$this->tableExists($table)) {
                continue;
            }
            $rows += count($this->factory->global($table)->all());
        }
        foreach ($this->tenantIds($options) as $tenantId) {
            $ctx = TenantContext::forTenant($tenantId);
            foreach ($this->tenantTables as $table) {
                if (!$this->tableExists($table)) {
                    continue;
                }
                $rows += count($this->factory->tenant($table, $ctx)->all());
            }
        }

        return new DataPackEstimate($rows, 0, $rows . ' rows');
    }

    public function export(PackSink $sink, ExportOptions $options): void
    {
        $log = $options->progress;
        $this->log($log, sprintf(
            '%s · export begin · global_tables=[%s] tenant_tables=[%s] scope=%s',
            $this->packId,
            implode(', ', $this->globalTables) ?: '—',
            implode(', ', $this->tenantTables) ?: '—',
            $options->scope,
        ));
        $payload = [
            'tenant_tables' => $this->tenantTables,
            'global_tables' => $this->globalTables,
            'global' => [],
            'tenants' => [],
        ];
        $totalRows = 0;
        foreach ($this->globalTables as $table) {
            if (!$this->tableExists($table)) {
                $this->log($log, sprintf('%s · skip missing global.%s', $this->packId, $table));
                $payload['global'][$table] = [];
                continue;
            }
            $started = hrtime(true);
            $this->log($log, sprintf('%s · reading global.%s', $this->packId, $table));
            $rows = [];
            foreach ($this->factory->global($table)->all() as $row) {
                $rows[] = $this->scrub($row, $options->includeSecrets);
            }
            $n = count($rows);
            $totalRows += $n;
            $payload['global'][$table] = $rows;
            $this->log($log, sprintf(
                '%s · exported global.%s · %d row(s) in %dms',
                $this->packId,
                $table,
                $n,
                (int) ((hrtime(true) - $started) / 1_000_000),
            ), ['table' => $table, 'scope' => 'global', 'rows' => $n]);
        }
        $tenantIds = $this->tenantIds($options);
        $this->log($log, sprintf('%s · exporting %d tenant(s)', $this->packId, count($tenantIds)));
        foreach ($tenantIds as $tenantId) {
            $ctx = TenantContext::forTenant($tenantId);
            $tenantData = [];
            $tenantRows = 0;
            foreach ($this->tenantTables as $table) {
                if (!$this->tableExists($table)) {
                    $this->log($log, sprintf('%s · skip missing tenant.%s', $this->packId, $table));
                    $tenantData[$table] = [];
                    continue;
                }
                $started = hrtime(true);
                $rows = [];
                $skippedHistory = 0;
                foreach ($this->factory->tenant($table, $ctx)->all() as $row) {
                    if (!$this->withinHistory($row, $options)) {
                        $skippedHistory++;
                        continue;
                    }
                    $rows[] = $this->scrub($row, $options->includeSecrets);
                }
                $n = count($rows);
                $tenantRows += $n;
                $totalRows += $n;
                $tenantData[$table] = $rows;
                $suffix = $skippedHistory > 0 ? sprintf(' · skipped_history=%d', $skippedHistory) : '';
                $this->log($log, sprintf(
                    '%s · exported tenant.%s · tenant=%s · %d row(s) in %dms%s',
                    $this->packId,
                    $table,
                    $tenantId,
                    $n,
                    (int) ((hrtime(true) - $started) / 1_000_000),
                    $suffix,
                ), ['table' => $table, 'tenant_id' => $tenantId, 'rows' => $n]);
            }
            $payload['tenants'][$tenantId] = $tenantData;
            $this->log($log, sprintf(
                '%s · tenant %s done · %d row(s) across %d table(s)',
                $this->packId,
                $tenantId,
                $tenantRows,
                count($this->tenantTables),
            ));
        }
        $started = hrtime(true);
        $sink->writeJson('tables.json', $payload);
        $this->log($log, sprintf(
            '%s · wrote tables.json · %d total row(s) in %dms',
            $this->packId,
            $totalRows,
            (int) ((hrtime(true) - $started) / 1_000_000),
        ), ['rows' => $totalRows]);
    }

    public function import(PackSource $source, ImportOptions $options): DataPackImportReport
    {
        $log = $options->progress;
        if (!$source->exists('tables.json')) {
            $this->log($log, sprintf('%s · import FAILED · tables.json missing', $this->packId));

            return new DataPackImportReport(errors: ['tables.json missing']);
        }
        /** @var array<string, mixed> $payload */
        $payload = $source->readJson('tables.json');
        $this->log($log, sprintf(
            '%s · import begin · mode=%s scope=%s dry_run=%s',
            $this->packId,
            $options->mode,
            $options->scope,
            $options->dryRun ? 'yes' : 'no',
        ));
        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $warnings = [];

        $global = is_array($payload['global'] ?? null) ? $payload['global'] : [];
        foreach ($this->globalTables as $table) {
            if (!$this->tableExists($table)) {
                $this->log($log, sprintf('%s · skip missing global.%s on import', $this->packId, $table));
                continue;
            }
            $rows = is_array($global[$table] ?? null) ? $global[$table] : [];
            $this->log($log, sprintf(
                '%s · import global.%s · %d row(s) from archive',
                $this->packId,
                $table,
                count($rows),
            ), ['table' => $table, 'scope' => 'global', 'rows' => count($rows)]);
            if ($options->mode === 'replace' && !$options->dryRun && $options->scope === 'appliance') {
                $cleared = 0;
                foreach ($this->factory->global($table)->all() as $existing) {
                    $this->factory->global($table)->delete((string) $existing['id']);
                    $cleared++;
                }
                $this->log($log, sprintf('%s · replace cleared global.%s · %d row(s)', $this->packId, $table, $cleared));
            }
            $tableInserted = 0;
            $tableUpdated = 0;
            $tableSkipped = 0;
            $tableErrors = 0;
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['id'])) {
                    $skipped++;
                    $tableSkipped++;
                    continue;
                }
                $id = (string) $row['id'];
                $row = $this->scrub($row, $options->includeSecrets);
                if ($options->dryRun) {
                    $existing = $this->factory->global($table)->find($id);
                    if ($existing === null) {
                        $inserted++;
                        $tableInserted++;
                    } else {
                        $updated++;
                        $tableUpdated++;
                    }
                    continue;
                }
                try {
                    $existing = $this->factory->global($table)->find($id);
                    if ($existing === null) {
                        $this->factory->global($table)->insert($row);
                        $inserted++;
                        $tableInserted++;
                    } else {
                        $this->factory->global($table)->update($id, $row);
                        $updated++;
                        $tableUpdated++;
                    }
                } catch (\Throwable $e) {
                    $err = $table . '/' . $id . ': ' . $e->getMessage();
                    $errors[] = $err;
                    $tableErrors++;
                    if ($tableErrors <= 5) {
                        $this->log($log, sprintf('%s · ERROR global.%s id=%s · %s', $this->packId, $table, $id, $e->getMessage()));
                    }
                }
            }
            $this->log($log, sprintf(
                '%s · global.%s done · inserted=%d updated=%d skipped=%d errors=%d',
                $this->packId,
                $table,
                $tableInserted,
                $tableUpdated,
                $tableSkipped,
                $tableErrors,
            ));
        }

        $tenants = is_array($payload['tenants'] ?? null) ? $payload['tenants'] : [];
        $this->log($log, sprintf('%s · import %d tenant block(s) from archive', $this->packId, count($tenants)));
        foreach ($tenants as $tenantId => $tables) {
            $tenantId = (string) $tenantId;
            if ($options->scope === 'tenant' && $options->tenantId !== null && $options->tenantId !== $tenantId) {
                // allow remap into target tenant below
            }
            $targetTenant = ($options->scope === 'tenant' && $options->tenantId !== null)
                ? $options->tenantId
                : $tenantId;
            if ($options->scope === 'tenant' && $options->tenantId !== null && $tenantId !== $options->tenantId && count($tenants) > 1) {
                $this->log($log, sprintf('%s · skip archive tenant %s (scoped to %s)', $this->packId, $tenantId, $options->tenantId));
                continue;
            }
            if (!$this->tenantExists($targetTenant)) {
                $err = 'Unknown tenant ' . $targetTenant;
                $errors[] = $err;
                $this->log($log, sprintf('%s · ERROR · %s', $this->packId, $err));
                continue;
            }
            $ctx = TenantContext::forTenant($targetTenant);
            if (!is_array($tables)) {
                continue;
            }
            $this->log($log, sprintf('%s · import tenant=%s (from archive tenant=%s)', $this->packId, $targetTenant, $tenantId));
            if ($options->mode === 'replace' && !$options->dryRun) {
                foreach (array_reverse($this->tenantTables) as $table) {
                    if (!$this->tableExists($table)) {
                        continue;
                    }
                    $cleared = 0;
                    foreach ($this->factory->tenant($table, $ctx)->all() as $existing) {
                        $this->factory->tenant($table, $ctx)->delete((string) $existing['id']);
                        $cleared++;
                    }
                    $this->log($log, sprintf(
                        '%s · replace cleared tenant.%s · tenant=%s · %d row(s)',
                        $this->packId,
                        $table,
                        $targetTenant,
                        $cleared,
                    ));
                }
            }
            foreach ($this->tenantTables as $table) {
                if (!$this->tableExists($table)) {
                    $this->log($log, sprintf('%s · skip missing tenant.%s on import', $this->packId, $table));
                    continue;
                }
                $rows = is_array($tables[$table] ?? null) ? $tables[$table] : [];
                $this->log($log, sprintf(
                    '%s · import tenant.%s · tenant=%s · %d row(s)',
                    $this->packId,
                    $table,
                    $targetTenant,
                    count($rows),
                ), ['table' => $table, 'tenant_id' => $targetTenant, 'rows' => count($rows)]);
                $tableInserted = 0;
                $tableUpdated = 0;
                $tableSkipped = 0;
                $tableErrors = 0;
                foreach ($rows as $row) {
                    if (!is_array($row) || empty($row['id'])) {
                        $skipped++;
                        $tableSkipped++;
                        continue;
                    }
                    $id = (string) $row['id'];
                    $row = $this->scrub($row, $options->includeSecrets);
                    if ($options->dryRun) {
                        $existing = $this->factory->tenant($table, $ctx)->find($id);
                        if ($existing === null) {
                            $inserted++;
                            $tableInserted++;
                        } else {
                            $updated++;
                            $tableUpdated++;
                        }
                        continue;
                    }
                    try {
                        $existing = $this->factory->tenant($table, $ctx)->find($id);
                        if ($existing === null) {
                            $this->factory->tenant($table, $ctx)->insert($row);
                            $inserted++;
                            $tableInserted++;
                        } else {
                            $this->factory->tenant($table, $ctx)->update($id, $row);
                            $updated++;
                            $tableUpdated++;
                        }
                    } catch (\Throwable $e) {
                        $errors[] = $table . '/' . $id . ': ' . $e->getMessage();
                        $tableErrors++;
                        if ($tableErrors <= 5) {
                            $this->log($log, sprintf(
                                '%s · ERROR tenant.%s tenant=%s id=%s · %s',
                                $this->packId,
                                $table,
                                $targetTenant,
                                $id,
                                $e->getMessage(),
                            ));
                        }
                    }
                }
                $this->log($log, sprintf(
                    '%s · tenant.%s done · tenant=%s · inserted=%d updated=%d skipped=%d errors=%d',
                    $this->packId,
                    $table,
                    $targetTenant,
                    $tableInserted,
                    $tableUpdated,
                    $tableSkipped,
                    $tableErrors,
                ));
            }
        }

        $this->log($log, sprintf(
            '%s · import summary · inserted=%d updated=%d skipped=%d errors=%d',
            $this->packId,
            $inserted,
            $updated,
            $skipped,
            count($errors),
        ));
        if (count($errors) > 5) {
            $this->log($log, sprintf('%s · %d error(s) total (first 5 logged above)', $this->packId, count($errors)));
        }

        return new DataPackImportReport($inserted, $updated, $skipped, $errors, $warnings);
    }

    public function verify(PackSource $source): DataPackVerifyReport
    {
        if (!$source->exists('tables.json')) {
            return new DataPackVerifyReport(false, 0, ['tables.json missing']);
        }
        try {
            /** @var array<string, mixed> $payload */
            $payload = $source->readJson('tables.json');
        } catch (\Throwable $e) {
            return new DataPackVerifyReport(false, 0, [$e->getMessage()]);
        }
        $rows = 0;
        foreach (($payload['global'] ?? []) as $list) {
            if (is_array($list)) {
                $rows += count($list);
            }
        }
        foreach (($payload['tenants'] ?? []) as $tables) {
            if (!is_array($tables)) {
                continue;
            }
            foreach ($tables as $list) {
                if (is_array($list)) {
                    $rows += count($list);
                }
            }
        }

        return new DataPackVerifyReport(true, $rows);
    }

    /** @param array<string, mixed> $context */
    private function log(?DataPackProgress $progress, string $message, array $context = []): void
    {
        $progress?->info($message, $context);
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1',
        );
        $stmt->execute([$table]);

        return (bool) $stmt->fetchColumn();
    }

    /** @return list<string> */
    private function tenantIds(ExportOptions $options): array
    {
        if ($options->scope === 'tenant' && $options->tenantId !== null && $options->tenantId !== '') {
            return [$options->tenantId];
        }
        $ids = [];
        $stmt = $this->connection->pdo()->query('SELECT id FROM tenants_tenants ORDER BY id');
        if ($stmt === false) {
            return [];
        }
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $ids[] = (string) $row['id'];
        }

        return $ids;
    }

    private function tenantExists(string $tenantId): bool
    {
        $stmt = $this->connection->pdo()->prepare('SELECT id FROM tenants_tenants WHERE id = ? LIMIT 1');
        $stmt->execute([$tenantId]);

        return (bool) $stmt->fetchColumn();
    }

    /** @param array<string, mixed> $row */
    private function withinHistory(array $row, ExportOptions $options): bool
    {
        if ($this->historyColumn === null || $options->since === null || $options->since === '') {
            return true;
        }
        $raw = $row[$this->historyColumn] ?? $row['created_at'] ?? null;
        if ($raw === null || $raw === '') {
            return true;
        }

        return strcmp((string) $raw, $options->since) >= 0;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function scrub(array $row, bool $includeSecrets): array
    {
        if ($includeSecrets || $this->secretColumns === []) {
            return $row;
        }
        foreach ($this->secretColumns as $col) {
            if (array_key_exists($col, $row)) {
                $row[$col] = null;
            }
        }

        return $row;
    }
}
