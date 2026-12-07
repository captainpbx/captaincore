<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Schema;

use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\Exception\DatabaseException;

final class SchemaCompiler
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function createTableSql(Blueprint $blueprint): string
    {
        $blueprint->finalize();
        $driver = $this->connection->driver();
        $table = $this->connection->quoteIdentifier($blueprint->name);
        $lines = [];
        foreach ($blueprint->columns() as $column) {
            $lines[] = '  ' . $this->columnSql($column, $driver);
        }
        foreach ($blueprint->foreignKeys() as $fk) {
            $lines[] = sprintf(
                '  CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s)',
                $this->connection->quoteIdentifier('fk_' . $blueprint->name . '_' . $fk['column']),
                $this->connection->quoteIdentifier($fk['column']),
                $this->connection->quoteIdentifier($fk['table']),
                $this->connection->quoteIdentifier($fk['ref']),
            );
        }

        $sql = 'CREATE TABLE ' . $table . " (\n" . implode(",\n", $lines) . "\n)";
        if ($driver === 'mysql') {
            $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        }

        return $sql;
    }

    /**
     * @return list<string>
     */
    public function indexSql(Blueprint $blueprint): array
    {
        $blueprint->finalize();
        $sqls = [];
        $i = 0;
        foreach ($blueprint->uniqueIndexes() as $cols) {
            $sqls[] = $this->indexStatement($blueprint->name, $cols, true, $i++);
        }
        foreach ($blueprint->indexes() as $cols) {
            $sqls[] = $this->indexStatement($blueprint->name, $cols, false, $i++);
        }

        return $sqls;
    }

    private function columnSql(Column $column, string $driver): string
    {
        $name = $this->connection->quoteIdentifier($column->name);
        $type = match ($column->type) {
            'ulid' => $driver === 'mysql' ? 'CHAR(26)' : 'TEXT',
            'string' => $driver === 'mysql'
                ? 'VARCHAR(' . max(1, $column->length ?? 255) . ')'
                : 'TEXT',
            'text' => 'TEXT',
            'json' => $driver === 'mysql' ? 'JSON' : 'TEXT',
            'integer' => $driver === 'mysql' ? 'INT' : 'INTEGER',
            'bigint' => $driver === 'mysql' ? 'BIGINT' : 'INTEGER',
            'boolean' => $driver === 'mysql' ? 'TINYINT(1)' : 'INTEGER',
            'datetime' => $driver === 'mysql' ? 'DATETIME(6)' : 'TEXT',
            default => throw new DatabaseException('Unknown column type: ' . $column->type),
        };
        $null = $column->nullable ? 'NULL' : 'NOT NULL';
        $pk = $column->primary ? ' PRIMARY KEY' : '';

        return $name . ' ' . $type . ' ' . $null . $pk;
    }

    /**
     * @param list<string> $columns
     */
    public function indexName(string $table, array $columns, bool $unique = false, int $seq = 0): string
    {
        $suffix = implode('_', $columns);
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $suffix)) {
            $suffix = 'idx' . $seq;
        }
        $indexName = $table . '_' . $suffix . ($unique ? '_uq' : '_idx');
        if (strlen($indexName) > 60) {
            $indexName = $table . '_i' . $seq;
        }

        return $indexName;
    }

    /**
     * @param list<string> $columns
     */
    private function indexStatement(string $table, array $columns, bool $unique, int $seq): string
    {
        $indexName = $this->indexName($table, $columns, $unique, $seq);
        $quotedCols = implode(', ', array_map(
            fn (string $c): string => $this->connection->quoteIdentifier($c),
            $columns,
        ));
        $kw = $unique ? 'UNIQUE INDEX' : 'INDEX';

        return sprintf(
            'CREATE %s %s ON %s (%s)',
            $kw,
            $this->connection->quoteIdentifier($indexName),
            $this->connection->quoteIdentifier($table),
            $quotedCols,
        );
    }

    /**
     * @param list<string> $columns
     */
    public function createIndexSql(string $table, array $columns, bool $unique = false): string
    {
        return $this->indexStatement($table, $columns, $unique, 0);
    }
}
