<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Migration;

use CaptainPbx\CaptainCore\Database\Exception\MigrationException;
use CaptainPbx\CaptainCore\Database\Schema\Blueprint;
use CaptainPbx\CaptainCore\Database\Schema\Schema;
use CaptainPbx\CaptainCore\Database\Schema\SchemaDocument;
use CaptainPbx\CaptainCore\Database\TableKind;

/**
 * Applies a YAML schema document: create tables, add indexes/uniques, alter columns.
 */
final class YamlMigration implements Migration, OwnsTables
{
    public function __construct(
        private readonly SchemaDocument $document,
    ) {
    }

    public static function fromFile(string $path): self
    {
        return new self(SchemaDocument::fromFile($path));
    }

    public function module(): string
    {
        return $this->document->module;
    }

    public function version(): string
    {
        return $this->document->version;
    }

    public function description(): string
    {
        return $this->document->name;
    }

    public function ownedTables(): array
    {
        return $this->document->ownedTables();
    }

    public function up(Schema $schema): void
    {
        $raw = $this->document->raw;
        $tables = $raw['tables'] ?? [];
        if (is_array($tables)) {
            foreach ($tables as $name => $def) {
                if (!is_string($name) || !is_array($def)) {
                    throw new MigrationException('Invalid table entry in ' . $this->document->path);
                }
                try {
                    $kind = TableKind::from(strtoupper((string) ($def['kind'] ?? '')));
                } catch (\ValueError) {
                    throw new MigrationException('Invalid table kind for "' . $name . '" in ' . $this->document->path);
                }
                $schema->create($name, $kind, function (Blueprint $table) use ($def): void {
                    $this->applyTable($table, $def);
                });
            }
        }
        $this->applyAlters($schema, $raw['alter'] ?? null);
        $this->applyStandaloneIndexes($schema, $raw['indexes'] ?? null, false);
        $this->applyStandaloneIndexes($schema, $raw['unique'] ?? null, true);
    }

    /**
     * @param array<string, mixed> $def
     */
    private function applyTable(Blueprint $table, array $def): void
    {
        $columns = $def['columns'] ?? [];
        if (is_array($columns)) {
            foreach ($columns as $name => $spec) {
                if (!is_string($name)) {
                    throw new MigrationException('Column name must be a string in ' . $this->document->path);
                }
                $this->addColumn($table, $name, is_array($spec) ? $spec : ['type' => (string) $spec]);
            }
        }
        foreach ($this->columnLists($def['unique'] ?? null) as $cols) {
            $table->unique($cols);
        }
        foreach ($this->columnLists($def['indexes'] ?? null) as $cols) {
            $table->index($cols);
        }
        $foreign = $def['foreign'] ?? [];
        if (is_array($foreign)) {
            foreach ($foreign as $fk) {
                if (!is_array($fk) || !isset($fk['column'], $fk['table'])) {
                    throw new MigrationException('foreign needs column and table in ' . $this->document->path);
                }
                $table->foreignUlid((string) $fk['column'], (string) $fk['table'], (string) ($fk['ref'] ?? 'id'));
            }
        }
    }

    /**
     * @param array<string, mixed> $spec
     */
    private function addColumn(Blueprint $table, string $name, array $spec): void
    {
        $type = strtolower((string) ($spec['type'] ?? 'string'));
        match ($type) {
            'ulid' => !empty($spec['primary']) ? $table->ulidPrimary($name) : $table->ulid($name),
            'string' => $table->string($name, (int) ($spec['length'] ?? 255)),
            'text' => $table->text($name),
            'json' => $table->json($name),
            'integer' => $table->integer($name),
            'bigint' => $table->bigint($name),
            'boolean' => $table->boolean($name),
            'datetime' => $table->datetime($name),
            default => throw new MigrationException('Unknown column type "' . $type . '" in ' . $this->document->path),
        };
        if (!empty($spec['nullable'])) {
            $table->nullable();
        }
    }

    private function applyStandaloneIndexes(Schema $schema, mixed $block, bool $forceUnique): void
    {
        if (!is_array($block)) {
            return;
        }
        foreach ($block as $table => $indexes) {
            if (!is_string($table) || !is_array($indexes)) {
                throw new MigrationException('indexes/unique must map table => list in ' . $this->document->path);
            }
            foreach ($indexes as $spec) {
                if (is_array($spec) && array_is_list($spec) && isset($spec[0]) && is_string($spec[0])) {
                    /** @var list<string> $spec */
                    $schema->createIndex($table, $spec, $forceUnique);
                    continue;
                }
                if (!is_array($spec) || !isset($spec['columns']) || !is_array($spec['columns'])) {
                    throw new MigrationException('Index needs a column list in ' . $this->document->path);
                }
                $cols = [];
                foreach ($spec['columns'] as $col) {
                    $cols[] = (string) $col;
                }
                $schema->createIndex($table, $cols, $forceUnique || !empty($spec['unique']));
            }
        }
    }

    private function applyAlters(Schema $schema, mixed $alters): void
    {
        if (!is_array($alters)) {
            return;
        }
        foreach ($alters as $change) {
            if (!is_array($change) || !isset($change['table'])) {
                throw new MigrationException('alter entries need table in ' . $this->document->path);
            }
            $table = (string) $change['table'];
            $modify = $change['change'] ?? [];
            if (is_array($modify)) {
                foreach ($modify as $column => $spec) {
                    if (!is_string($column)) {
                        continue;
                    }
                    $info = is_array($spec) ? $spec : ['type' => (string) $spec];
                    $type = strtolower((string) ($info['type'] ?? ''));
                    if ($type === 'string') {
                        $schema->modifyStringLength($table, $column, (int) ($info['length'] ?? 255), !empty($info['nullable']));
                        continue;
                    }
                    if ($type !== 'bigint' && $type !== 'integer') {
                        throw new MigrationException('alter change supports integer|bigint|string in ' . $this->document->path);
                    }
                    $schema->modifyColumnType($table, $column, $type, !empty($info['nullable']));
                }
            }
            $add = $change['add'] ?? [];
            if (!is_array($add)) {
                continue;
            }
            foreach ($add as $column => $spec) {
                if (!is_string($column) || $schema->hasColumn($table, $column)) {
                    continue;
                }
                $info = is_array($spec) ? $spec : ['type' => (string) $spec];
                $type = strtolower((string) ($info['type'] ?? 'string'));
                $nullable = !empty($info['nullable']);
                if ($type === 'boolean') {
                    $schema->addBooleanColumn($table, $column, (bool) ($info['default'] ?? false));
                    continue;
                }
                if ($type === 'string') {
                    $default = $info['default'] ?? null;
                    $schema->addStringColumn(
                        $table,
                        $column,
                        (int) ($info['length'] ?? 255),
                        $nullable,
                        is_string($default) ? $default : null,
                    );
                    continue;
                }
                if ($type === 'integer' || $type === 'bigint') {
                    $default = $info['default'] ?? null;
                    $n = is_int($default) || is_numeric($default) ? (int) $default : null;
                    if ($type === 'bigint') {
                        $schema->addBigintColumn($table, $column, $nullable, $n);
                    } else {
                        $schema->addIntegerColumn($table, $column, $nullable, $n);
                    }
                    continue;
                }
                throw new MigrationException('alter add supports string|boolean|integer|bigint in ' . $this->document->path);
            }
        }
    }

    /**
     * @return list<list<string>>
     */
    private function columnLists(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $cols) {
            if (!is_array($cols)) {
                throw new MigrationException('unique/indexes entries must be column lists in ' . $this->document->path);
            }
            $row = [];
            foreach ($cols as $col) {
                $row[] = (string) $col;
            }
            $out[] = $row;
        }

        return $out;
    }
}
