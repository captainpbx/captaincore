<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Schema;

use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\TableKind;
use Closure;

final class Schema
{
    public function __construct(
        private readonly Connection $connection,
        private readonly SchemaCompiler $compiler,
    ) {
    }

    /**
     * @param Closure(Blueprint): void $define
     */
    public function create(string $name, TableKind $kind, Closure $define): void
    {
        $blueprint = new Blueprint($name, $kind);
        $define($blueprint);
        $blueprint->finalize();
        $this->connection->execRaw($this->compiler->createTableSql($blueprint));
        foreach ($this->compiler->indexSql($blueprint) as $sql) {
            $this->connection->execRaw($sql);
        }
    }

    public function dropIfExists(string $name): void
    {
        $this->connection->execRaw('DROP TABLE IF EXISTS ' . $this->connection->quoteIdentifier($name));
    }

    public function renameTable(string $from, string $to): void
    {
        $this->connection->execRaw(
            'ALTER TABLE ' . $this->connection->quoteIdentifier($from)
            . ' RENAME TO ' . $this->connection->quoteIdentifier($to),
        );
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     */
    public function execute(string $sql, array $params = []): void
    {
        $this->connection->execute($sql, $params);
    }

    public function renameColumn(string $table, string $from, string $to): void
    {
        $this->connection->execRaw(sprintf(
            'ALTER TABLE %s RENAME COLUMN %s TO %s',
            $this->connection->quoteIdentifier($table),
            $this->connection->quoteIdentifier($from),
            $this->connection->quoteIdentifier($to),
        ));
    }

    /**
     * @param list<string> $columns
     */
    public function createIndex(string $table, array $columns, bool $unique = false): void
    {
        // Idempotent: YAML alter migrations may re-declare a unique already created with the table.
        $name = $this->compiler->indexName($table, $columns, $unique);
        if ($this->hasIndex($table, $name)) {
            return;
        }
        $this->connection->execRaw($this->compiler->createIndexSql($table, $columns, $unique));
    }

    public function dropIndexIfExists(string $table, string $indexName): void
    {
        if (!$this->hasIndex($table, $indexName)) {
            return;
        }
        if ($this->connection->driver() === 'mysql') {
            $this->connection->execRaw(sprintf(
                'ALTER TABLE %s DROP INDEX %s',
                $this->connection->quoteIdentifier($table),
                $this->connection->quoteIdentifier($indexName),
            ));

            return;
        }
        $this->connection->execRaw('DROP INDEX IF EXISTS ' . $this->connection->quoteIdentifier($indexName));
    }

    public function hasIndex(string $table, string $indexName): bool
    {
        if (!$this->hasTable($table)) {
            return false;
        }
        if ($this->connection->driver() === 'mysql') {
            $row = $this->connection->selectOne(
                'SELECT INDEX_NAME AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
                [$table, $indexName],
            );

            return $row !== null;
        }
        $row = $this->connection->selectOne(
            "SELECT name FROM sqlite_master WHERE type = 'index' AND name = ?",
            [$indexName],
        );

        return $row !== null;
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $params = []): array
    {
        return $this->connection->select($sql, $params);
    }

    public function hasColumn(string $table, string $column): bool
    {
        if (!$this->hasTable($table)) {
            return false;
        }
        if ($this->connection->driver() === 'mysql') {
            $row = $this->connection->selectOne(
                'SELECT COLUMN_NAME AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column],
            );

            return $row !== null;
        }
        foreach ($this->connection->select(
            'PRAGMA table_info(' . $this->connection->quoteIdentifier($table) . ')',
        ) as $row) {
            if ((string) ($row['name'] ?? '') === $column) {
                return true;
            }
        }

        return false;
    }

    public function addBooleanColumn(string $table, string $column, bool $default): void
    {
        $type = $this->connection->driver() === 'mysql' ? 'TINYINT(1)' : 'INTEGER';
        $this->connection->execRaw(sprintf(
            'ALTER TABLE %s ADD COLUMN %s %s NOT NULL DEFAULT %d',
            $this->connection->quoteIdentifier($table),
            $this->connection->quoteIdentifier($column),
            $type,
            $default ? 1 : 0,
        ));
    }

    public function addStringColumn(string $table, string $column, int $length, bool $nullable = false, ?string $default = null): void
    {
        $type = $this->connection->driver() === 'mysql' ? 'VARCHAR(' . $length . ')' : 'TEXT';
        $nullSql = $nullable ? 'NULL' : 'NOT NULL';
        $defaultSql = '';
        if ($default !== null) {
            $defaultSql = " DEFAULT '" . str_replace("'", "''", $default) . "'";
        }
        $this->connection->execRaw(sprintf(
            'ALTER TABLE %s ADD COLUMN %s %s %s%s',
            $this->connection->quoteIdentifier($table),
            $this->connection->quoteIdentifier($column),
            $type,
            $nullSql,
            $defaultSql,
        ));
    }

    public function addIntegerColumn(string $table, string $column, bool $nullable = false, ?int $default = null): void
    {
        $this->addNumericColumn($table, $column, $this->connection->driver() === 'mysql' ? 'INT' : 'INTEGER', $nullable, $default);
    }

    public function addBigintColumn(string $table, string $column, bool $nullable = false, ?int $default = null): void
    {
        $this->addNumericColumn($table, $column, $this->connection->driver() === 'mysql' ? 'BIGINT' : 'INTEGER', $nullable, $default);
    }

    public function modifyStringLength(string $table, string $column, int $length, bool $nullable = false): void
    {
        if ($this->connection->driver() !== 'mysql') {
            return;
        }
        $this->connection->execRaw(sprintf(
            'ALTER TABLE %s MODIFY COLUMN %s VARCHAR(%d) %s',
            $this->connection->quoteIdentifier($table),
            $this->connection->quoteIdentifier($column),
            max(1, $length),
            $nullable ? 'NULL' : 'NOT NULL',
        ));
    }

    public function modifyColumnType(string $table, string $column, string $logicalType, bool $nullable = false): void
    {
        if ($this->connection->driver() !== 'mysql') {
            return;
        }
        $sqlType = match ($logicalType) {
            'bigint' => 'BIGINT',
            'integer' => 'INT',
            default => throw new \InvalidArgumentException('modifyColumnType supports integer|bigint'),
        };
        $this->connection->execRaw(sprintf(
            'ALTER TABLE %s MODIFY COLUMN %s %s %s',
            $this->connection->quoteIdentifier($table),
            $this->connection->quoteIdentifier($column),
            $sqlType,
            $nullable ? 'NULL' : 'NOT NULL',
        ));
    }

    private function addNumericColumn(string $table, string $column, string $type, bool $nullable, ?int $default): void
    {
        $nullSql = $nullable ? 'NULL' : 'NOT NULL';
        $defaultSql = '';
        if ($default !== null) {
            $defaultSql = ' DEFAULT ' . $default;
        } elseif (!$nullable) {
            $defaultSql = ' DEFAULT 0';
        }
        $this->connection->execRaw(sprintf(
            'ALTER TABLE %s ADD COLUMN %s %s %s%s',
            $this->connection->quoteIdentifier($table),
            $this->connection->quoteIdentifier($column),
            $type,
            $nullSql,
            $defaultSql,
        ));
    }

    public function hasTable(string $name): bool
    {
        if ($this->connection->driver() === 'mysql') {
            $row = $this->connection->selectOne(
                'SELECT TABLE_NAME AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$name],
            );

            return $row !== null;
        }

        $row = $this->connection->selectOne(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$name],
        );

        return $row !== null;
    }
}
