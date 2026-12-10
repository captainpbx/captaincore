<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\Migration\MigrationLocator;
use CaptainPbx\CaptainCore\Database\Schema\Schema;
use CaptainPbx\CaptainCore\Database\Schema\SchemaDocument;
use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\CaptainCore\Media\TenantMediaPaths;

/**
 * Deletes one organization's rows from every TENANT table in the schema registry.
 * Table names come from the migrations, not a module list. The media folder is
 * removed separately, after the database transaction commits.
 */
final class TenantDataPurge
{
    public function __construct(
        private readonly MigrationLocator $locator,
        private readonly Connection $connection,
        private readonly Schema $schema,
        private readonly TenantMediaPaths $paths,
    ) {
    }

    /**
     * @return list<string>
     */
    public function tenantTables(): array
    {
        return $this->ordered($this->discovered());
    }

    public function purge(string $tenantId): void
    {
        if (!Ulid::isValid($tenantId)) {
            return;
        }
        foreach ($this->tenantTables() as $table) {
            $this->deleteWhere($table, 'tenant_id = ?', [$tenantId]);
        }
        $this->removeJobHistory($tenantId);
    }

    public function removeJobHistory(string $tenantId): void
    {
        if (!Ulid::isValid($tenantId) || !$this->schema->hasTable('captaincore_job_schedules')) {
            return;
        }
        $ids = [];
        foreach ($this->connection->select(
            'SELECT id FROM captaincore_job_schedules WHERE scope_key = ? OR scope_key LIKE ?',
            [$tenantId, $tenantId . ':%'],
        ) as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id !== '') {
                $ids[] = $id;
            }
        }
        foreach ($ids as $id) {
            if ($this->schema->hasTable('captaincore_job_runs')) {
                $this->connection->execute('DELETE FROM captaincore_job_runs WHERE schedule_id = ?', [$id]);
            }
            $this->connection->execute('DELETE FROM captaincore_job_schedules WHERE id = ?', [$id]);
        }
    }

    /**
     * Rows whose organization no longer exists.
     *
     * @return array<string, int>
     */
    public function orphanCounts(): array
    {
        $counts = [];
        if (!$this->schema->hasTable('tenants_tenants')) {
            return $counts;
        }
        foreach ($this->tenantTables() as $table) {
            $n = $this->countWhere(
                $table,
                'tenant_id NOT IN (SELECT id FROM tenants_tenants)',
            );
            if ($n > 0) {
                $counts[$table] = $n;
            }
        }

        return $counts;
    }

    /**
     * @return array<string, int> counts removed
     */
    public function purgeOrphans(): array
    {
        $before = $this->orphanCounts();
        foreach (array_keys($before) as $table) {
            $this->deleteWhere($table, 'tenant_id NOT IN (SELECT id FROM tenants_tenants)');
        }

        return $before;
    }

    /**
     * @return list<string>
     */
    public function importJobIds(string $tenantId): array
    {
        if (!Ulid::isValid($tenantId) || !$this->schema->hasTable('captainimport_jobs')) {
            return [];
        }
        $ids = [];
        foreach ($this->connection->select('SELECT id FROM captainimport_jobs WHERE tenant_id = ?', [$tenantId]) as $row) {
            $id = (string) ($row['id'] ?? '');
            if (Ulid::isValid($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param list<string> $jobIds
     */
    public function removeImportJobDirs(array $jobIds): void
    {
        $root = $this->paths->dataRoot() . '/import';
        $realRoot = realpath($root);
        foreach ($jobIds as $jobId) {
            if (!Ulid::isValid($jobId)) {
                continue;
            }
            $dir = $root . '/' . $jobId;
            if (is_link($dir)) {
                @unlink($dir);
                continue;
            }
            if (!is_dir($dir)) {
                continue;
            }
            $real = realpath($dir);
            if ($realRoot === false || $real === false || $real !== $realRoot . '/' . $jobId) {
                continue;
            }
            $this->removeTree($real);
        }
    }

    public function removeMedia(string $tenantId): void
    {
        if (!Ulid::isValid($tenantId)) {
            return;
        }
        $root = $this->paths->tenantRoot($tenantId);
        $prefix = $this->paths->dataRoot() . '/tenants/';
        if (!str_starts_with($root, $prefix) || !is_dir($root)) {
            return;
        }
        $this->removeTree($root);
    }

    /**
     * @return array<string, list<string>> table => tenant tables it references
     */
    private function discovered(): array
    {
        $tables = [];
        foreach ($this->locator->locate() as $item) {
            $path = $item->path;
            if (str_ends_with($path, '.yaml') || str_ends_with($path, '.yml')) {
                $doc = SchemaDocument::fromFile($path);
                $raw = $doc->raw['tables'] ?? [];
                if (!is_array($raw)) {
                    continue;
                }
                foreach ($raw as $name => $def) {
                    if (!is_string($name) || !is_array($def)) {
                        continue;
                    }
                    if (strtoupper((string) ($def['kind'] ?? '')) !== 'TENANT') {
                        continue;
                    }
                    $refs = $tables[$name] ?? [];
                    $foreign = $def['foreign'] ?? [];
                    if (is_array($foreign)) {
                        foreach ($foreign as $fk) {
                            if (is_array($fk) && isset($fk['table']) && is_string($fk['table'])) {
                                $refs[$fk['table']] = true;
                            }
                        }
                    }
                    $tables[$name] = $refs;
                }
                continue;
            }
            $source = (string) @file_get_contents($path);
            if (preg_match_all("/create\\(\\s*'([a-z][a-z0-9_]*)'\\s*,\\s*TableKind::TENANT/", $source, $matches) !== false) {
                foreach ($matches[1] as $name) {
                    $tables[$name] ??= [];
                }
            }
        }

        return $tables;
    }

    /**
     * @param array<string, array<string, true>> $tables
     * @return list<string>
     */
    private function ordered(array $tables): array
    {
        $names = array_keys($tables);
        $blockedBy = [];
        foreach ($names as $name) {
            $blockedBy[$name] = [];
        }
        foreach ($tables as $name => $refs) {
            foreach (array_keys($refs) as $parent) {
                if ($parent !== $name && isset($blockedBy[$parent])) {
                    $blockedBy[$parent][$name] = true;
                }
            }
        }
        $order = [];
        $left = array_fill_keys($names, true);
        while ($left !== []) {
            $next = null;
            foreach (array_keys($left) as $name) {
                $wait = array_intersect_key($blockedBy[$name], $left);
                if ($wait === []) {
                    $next = $name;
                    break;
                }
            }
            if ($next === null) {
                $next = (string) array_key_first($left);
            }
            unset($left[$next]);
            $order[] = $next;
        }

        return $order;
    }

    /**
     * @param list<mixed> $params
     */
    private function deleteWhere(string $table, string $where, array $params = []): void
    {
        if (!$this->schema->hasTable($table)) {
            return;
        }
        $this->connection->execute(
            'DELETE FROM ' . $this->connection->quoteIdentifier($table) . ' WHERE ' . $where,
            $params,
        );
    }

    private function countWhere(string $table, string $where): int
    {
        if (!$this->schema->hasTable($table)) {
            return 0;
        }
        $row = $this->connection->selectOne(
            'SELECT COUNT(*) AS n FROM ' . $this->connection->quoteIdentifier($table) . ' WHERE ' . $where,
        );

        return (int) ($row['n'] ?? 0);
    }

    private function removeTree(string $dir): void
    {
        if (is_link($dir)) {
            @unlink($dir);

            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_link($path)) {
                @unlink($path);
                continue;
            }
            if (is_dir($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
