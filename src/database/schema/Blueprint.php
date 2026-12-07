<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Schema;

use CaptainPbx\CaptainCore\Database\Exception\InvalidTableDefinitionException;
use CaptainPbx\CaptainCore\Database\TableKind;

final class Blueprint
{
    /** @var list<Column> */
    private array $columns = [];

    /** @var list<list<string>> */
    private array $uniqueIndexes = [];

    /** @var list<list<string>> */
    private array $indexes = [];

    /** @var list<array{column: string, table: string, ref: string}> */
    private array $foreignKeys = [];

    private bool $softDeletes = false;

    private int $lastColumn = -1;

    public function __construct(
        public readonly string $name,
        public readonly TableKind $kind,
    ) {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            throw new InvalidTableDefinitionException('Invalid table name: ' . $name);
        }
    }

    public function ulidPrimary(string $name = 'id'): self
    {
        $this->columns[] = new Column($name, 'ulid', false, 26, true);
        $this->lastColumn = count($this->columns) - 1;

        return $this;
    }

    public function ulid(string $name): self
    {
        $this->columns[] = new Column($name, 'ulid', false, 26, false);
        $this->lastColumn = count($this->columns) - 1;

        return $this;
    }

    public function string(string $name, int $length = 255): self
    {
        $this->columns[] = new Column($name, 'string', false, $length, false);
        $this->lastColumn = count($this->columns) - 1;

        return $this;
    }

    public function text(string $name): self
    {
        $this->columns[] = new Column($name, 'text', false, null, false);
        $this->lastColumn = count($this->columns) - 1;

        return $this;
    }

    public function json(string $name): self
    {
        $this->columns[] = new Column($name, 'json', false, null, false);
        $this->lastColumn = count($this->columns) - 1;

        return $this;
    }

    public function integer(string $name): self
    {
        $this->columns[] = new Column($name, 'integer', false, null, false);
        $this->lastColumn = count($this->columns) - 1;

        return $this;
    }

    public function bigint(string $name): self
    {
        $this->columns[] = new Column($name, 'bigint', false, null, false);
        $this->lastColumn = count($this->columns) - 1;

        return $this;
    }

    public function boolean(string $name): self
    {
        $this->columns[] = new Column($name, 'boolean', false, null, false);
        $this->lastColumn = count($this->columns) - 1;

        return $this;
    }

    public function datetime(string $name): self
    {
        $this->columns[] = new Column($name, 'datetime', false, null, false);
        $this->lastColumn = count($this->columns) - 1;

        return $this;
    }

    public function timestamps(): self
    {
        $this->datetime('created_at');
        $this->datetime('updated_at');

        return $this;
    }

    public function softDeletes(): self
    {
        $this->softDeletes = true;
        $this->datetime('deleted_at');
        $this->nullable();

        return $this;
    }

    public function nullable(): self
    {
        if ($this->lastColumn < 0) {
            throw new InvalidTableDefinitionException('nullable() requires a column');
        }
        $this->columns[$this->lastColumn] = $this->columns[$this->lastColumn]->asNullable();

        return $this;
    }

    /**
     * @param list<string> $columns
     */
    public function unique(array $columns): self
    {
        $this->uniqueIndexes[] = $columns;

        return $this;
    }

    /**
     * @param list<string> $columns
     */
    public function index(array $columns): self
    {
        $this->indexes[] = $columns;

        return $this;
    }

    public function foreignUlid(string $column, string $onTable, string $onColumn = 'id'): self
    {
        if (!$this->hasColumn($column)) {
            $this->ulid($column);
        }
        $this->foreignKeys[] = ['column' => $column, 'table' => $onTable, 'ref' => $onColumn];

        return $this;
    }

    public function hasSoftDeletes(): bool
    {
        return $this->softDeletes;
    }

    /**
     * @return list<Column>
     */
    public function columns(): array
    {
        return $this->columns;
    }

    /**
     * @return list<list<string>>
     */
    public function uniqueIndexes(): array
    {
        return $this->uniqueIndexes;
    }

    /**
     * @return list<list<string>>
     */
    public function indexes(): array
    {
        return $this->indexes;
    }

    /**
     * @return list<array{column: string, table: string, ref: string}>
     */
    public function foreignKeys(): array
    {
        return $this->foreignKeys;
    }

    public function hasColumn(string $name): bool
    {
        foreach ($this->columns as $column) {
            if ($column->name === $name) {
                return true;
            }
        }

        return false;
    }

    public function finalize(): void
    {
        if (!$this->hasColumn('id')) {
            array_unshift($this->columns, new Column('id', 'ulid', false, 26, true));
        }

        if ($this->kind === TableKind::TENANT) {
            if (!$this->hasColumn('tenant_id')) {
                $idPos = 0;
                foreach ($this->columns as $i => $column) {
                    if ($column->name === 'id') {
                        $idPos = $i;
                        break;
                    }
                }
                array_splice($this->columns, $idPos + 1, 0, [new Column('tenant_id', 'ulid', false, 26, false)]);
            }
            $this->ensureIndex(['tenant_id']);
            foreach ($this->uniqueIndexes as $cols) {
                if ($cols === ['id']) {
                    continue;
                }
                if (!in_array('tenant_id', $cols, true)) {
                    throw new InvalidTableDefinitionException(
                        'TENANT unique indexes on "' . $this->name . '" must include tenant_id'
                    );
                }
            }
        } elseif ($this->hasColumn('tenant_id')) {
            throw new InvalidTableDefinitionException(
                $this->kind->value . ' table "' . $this->name . '" must not have tenant_id'
            );
        }

        if (!$this->hasColumn('created_at')) {
            $this->columns[] = new Column('created_at', 'datetime', false, null, false);
        }
        if (!$this->hasColumn('updated_at')) {
            $this->columns[] = new Column('updated_at', 'datetime', false, null, false);
        }
    }

    /**
     * @param list<string> $columns
     */
    private function ensureIndex(array $columns): void
    {
        foreach ($this->indexes as $existing) {
            if ($existing === $columns) {
                return;
            }
        }
        $this->indexes[] = $columns;
    }
}
