<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Migration;

use CaptainPbx\CaptainCore\Database\Clock;
use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\Schema\Blueprint;
use CaptainPbx\CaptainCore\Database\Schema\Schema;
use CaptainPbx\CaptainCore\Database\TableKind;
use CaptainPbx\CaptainCore\Database\Ulid;

final class MigrationRunner
{
    public const TABLE = 'framework_schema_migrations';
    public const MODULES_TABLE = 'framework_modules';

    public function __construct(
        private readonly Connection $connection,
        private readonly Schema $schema,
        private readonly Clock $clock,
        private readonly MigrationLocator $locator,
    ) {
    }

    /**
     * Discover module + framework migrations and apply pending ones.
     * Fresh databases bootstrap every implemented module as installed (except preinstall: false), then apply
     * that module's Database/ files.
     * Later modules stay uninstalled until Module Manager install.
     */
    public function migrate(): int
    {
        $applied = $this->applyDiscovered($this->locator->locateFramework());
        $this->bootstrapImplementedModules();
        $ids = $this->registeredModuleIds();
        if ($ids === []) {
            $ids = $this->locator->implementedIds();
        }

        return $applied + $this->applyDiscovered($this->locator->locateModules($ids));
    }

    /**
     * @return list<string>
     */
    public function ownedTables(string $moduleId): array
    {
        return $this->locator->ownedTables($moduleId);
    }

    public function forgetModule(string $moduleId): int
    {
        $this->ensureRegistry();
        $table = $this->connection->quoteIdentifier(self::TABLE);
        $col = $this->connection->quoteIdentifier('module');
        $rows = $this->connection->select('SELECT id FROM ' . $table . ' WHERE ' . $col . ' = ?', [$moduleId]);
        $this->connection->execute('DELETE FROM ' . $table . ' WHERE ' . $col . ' = ?', [$moduleId]);

        return count($rows);
    }

    public function migrateModule(string $moduleId): int
    {
        return $this->applyDiscovered($this->locator->locateModules([$moduleId]));
    }

    /**
     * @return list<array{version: string, name: string, applied: bool}>
     */
    public function schemaFor(string $moduleId): array
    {
        $out = [];
        foreach ($this->locator->locateModules([$moduleId]) as $item) {
            $out[] = [
                'version' => $item->version,
                'name' => $item->description,
                'applied' => $this->isApplied($item->module, $item->version),
            ];
        }

        return $out;
    }

    public function pendingCount(string $moduleId): int
    {
        $n = 0;
        foreach ($this->schemaFor($moduleId) as $row) {
            if (!$row['applied']) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param list<DiscoveredMigration> $items
     */
    private function applyDiscovered(array $items): int
    {
        return $this->applyMigrations(array_map(
            static fn (DiscoveredMigration $item): Migration => $item->migration,
            $items,
        ));
    }

    /**
     * @return list<string>
     */
    public function registeredModuleIds(): array
    {
        if (!$this->schema->hasTable(self::MODULES_TABLE)) {
            return [];
        }
        $table = $this->connection->quoteIdentifier(self::MODULES_TABLE);
        $rows = $this->connection->select('SELECT module_id FROM ' . $table . ' ORDER BY module_id');
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (string) $row['module_id'];
        }

        return $ids;
    }

    private function bootstrapImplementedModules(): void
    {
        if (!$this->schema->hasTable(self::MODULES_TABLE)) {
            return;
        }
        if ($this->registeredModuleIds() !== []) {
            return;
        }
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        $table = $this->connection->quoteIdentifier(self::MODULES_TABLE);
        foreach ($this->locator->implementedIds() as $id) {
            $manifest = $this->locator->catalog()->get($id);
            if (!$manifest->preinstall) {
                continue;
            }
            $version = $manifest->version;
            $this->connection->execute(
                'INSERT INTO ' . $table . ' (id, module_id, status, package_version, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
                [Ulid::generate(), $id, 'installed', $version, $now, $now],
            );
        }
    }

    /**
     * @param list<Migration> $migrations
     */
    public function applyMigrations(array $migrations): int
    {
        $this->ensureRegistry();
        $applied = 0;
        foreach ($migrations as $migration) {
            if ($this->isApplied($migration->module(), $migration->version())) {
                continue;
            }
            $this->connection->transactional(function () use ($migration, &$applied): void {
                $migration->up($this->schema);
                $this->record($migration);
                $applied++;
            });
        }

        return $applied;
    }

    public function isApplied(string $module, string $version): bool
    {
        $this->ensureRegistry();
        $row = $this->connection->selectOne(
            sprintf(
                'SELECT %s FROM %s WHERE %s = ? AND %s = ?',
                $this->connection->quoteIdentifier('id'),
                $this->connection->quoteIdentifier(self::TABLE),
                $this->connection->quoteIdentifier('module'),
                $this->connection->quoteIdentifier('version'),
            ),
            [$module, $version],
        );

        return $row !== null;
    }

    public function appliedCount(): int
    {
        if (!$this->connection->isConfigured() || !$this->connection->ping()) {
            return 0;
        }
        if (!$this->schema->hasTable(self::TABLE)) {
            return 0;
        }
        $row = $this->connection->selectOne(
            'SELECT COUNT(*) AS c FROM ' . $this->connection->quoteIdentifier(self::TABLE),
        );

        return (int) ($row['c'] ?? 0);
    }

    private function ensureRegistry(): void
    {
        if ($this->schema->hasTable(self::TABLE)) {
            return;
        }
        $this->schema->create(self::TABLE, TableKind::SYSTEM, function (Blueprint $table): void {
            $table->ulidPrimary();
            $table->string('module', 64);
            $table->string('version', 64);
            $table->string('name', 255);
            $table->unique(['module', 'version']);
        });
    }

    private function record(Migration $migration): void
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        $this->connection->execute(
            sprintf(
                'INSERT INTO %s (%s, %s, %s, %s, %s, %s) VALUES (?, ?, ?, ?, ?, ?)',
                $this->connection->quoteIdentifier(self::TABLE),
                $this->connection->quoteIdentifier('id'),
                $this->connection->quoteIdentifier('module'),
                $this->connection->quoteIdentifier('version'),
                $this->connection->quoteIdentifier('name'),
                $this->connection->quoteIdentifier('created_at'),
                $this->connection->quoteIdentifier('updated_at'),
            ),
            [
                Ulid::generate(),
                $migration->module(),
                $migration->version(),
                $migration->description(),
                $now,
                $now,
            ],
        );
    }
}
