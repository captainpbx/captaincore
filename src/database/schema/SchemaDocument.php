<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Schema;

use CaptainPbx\CaptainCore\Database\Exception\MigrationException;
use Symfony\Component\Yaml\Yaml;

/**
 * Parsed module schema file (YAML). Prefer this over PHP for CREATE TABLE / indexes.
 *
 * @phpstan-type ColumnSpec array{type?: string, length?: int, nullable?: bool, primary?: bool, default?: mixed}
 * @phpstan-type TableSpec array{kind: string, columns?: array<string, ColumnSpec>, unique?: list<list<string>>, indexes?: list<list<string>>, foreign?: list<array{column: string, table: string, ref?: string}>}
 */
final class SchemaDocument
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $module,
        public readonly string $version,
        public readonly string $name,
        public readonly array $raw,
        public readonly string $path,
    ) {
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw new MigrationException('Schema file not found: ' . $path);
        }
        $parsed = Yaml::parseFile($path);
        if (!is_array($parsed)) {
            throw new MigrationException('Schema YAML must be a mapping: ' . $path);
        }
        $module = trim((string) ($parsed['module'] ?? ''));
        $version = trim((string) ($parsed['version'] ?? ''));
        $name = trim((string) ($parsed['name'] ?? ''));
        if ($module === '' || $version === '' || $name === '') {
            throw new MigrationException('Schema YAML needs module, version, name: ' . $path);
        }
        if (!preg_match('/^\d{3,4}$/', $version)) {
            throw new MigrationException('Schema version must be NNN: ' . $path);
        }

        return new self($module, $version, $name, $parsed, $path);
    }

    /**
     * @return list<string>
     */
    public function ownedTables(): array
    {
        $tables = $this->raw['tables'] ?? [];
        if (!is_array($tables)) {
            return [];
        }
        $names = [];
        foreach (array_keys($tables) as $name) {
            $names[] = (string) $name;
        }

        return $names;
    }
}
