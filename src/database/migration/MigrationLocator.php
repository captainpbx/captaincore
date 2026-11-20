<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Migration;

use CaptainPbx\CaptainCore\Database\Exception\MigrationException;
use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleDependencyValidator;

final class MigrationLocator
{
    public function __construct(
        private readonly string $frameworkDatabaseDir,
        private readonly string $modulesDirectory,
        private readonly ModuleCatalog $catalog,
        private readonly ModuleDependencyValidator $validator,
    ) {
    }

    /**
     * @return list<DiscoveredMigration>
     */
    public function locateFramework(): array
    {
        return $this->fromDirectory('framework', $this->frameworkDatabaseDir);
    }

    /**
     * @param list<string> $moduleIds
     * @return list<DiscoveredMigration>
     */
    public function locateModules(array $moduleIds): array
    {
        $found = [];
        $allow = array_fill_keys($moduleIds, true);
        foreach ($this->validator->sortedIds($this->catalog->all()) as $id) {
            if (!isset($allow[$id])) {
                continue;
            }
            $found = [...$found, ...$this->fromDirectory($id, $this->moduleDatabaseDir($id))];
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    public function implementedIds(): array
    {
        $implemented = [];
        foreach ($this->catalog->implemented() as $manifest) {
            $implemented[$manifest->id] = true;
        }
        $ids = [];
        foreach ($this->validator->sortedIds($this->catalog->all()) as $id) {
            if (isset($implemented[$id])) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function catalog(): ModuleCatalog
    {
        return $this->catalog;
    }

    /**
     * Framework first, then every catalog module (used by low-level migrate() and tests).
     *
     * @return list<DiscoveredMigration>
     */
    public function locate(): array
    {
        $found = $this->fromDirectory('framework', $this->frameworkDatabaseDir);
        foreach ($this->validator->sortedIds($this->catalog->all()) as $id) {
            $found = [...$found, ...$this->fromDirectory($id, $this->moduleDatabaseDir($id))];
        }

        return $found;
    }

    /**
     * @param array<string, string> $moduleIdToDirectory
     * @return list<DiscoveredMigration>
     */
    public static function fromDirectories(array $moduleIdToDirectory): array
    {
        $found = [];
        foreach ($moduleIdToDirectory as $module => $dir) {
            $found = [...$found, ...self::readDirectory($module, $dir)];
        }

        return $found;
    }

    /**
     * @return list<DiscoveredMigration>
     */
    public function fromDirectory(string $module, string $directory): array
    {
        return self::readDirectory($module, $directory);
    }

    /**
     * @return list<DiscoveredMigration>
     */
    private static function readDirectory(string $module, string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }
        $dir = rtrim($directory, '/');
        $files = array_merge(
            glob($dir . '/*.php') ?: [],
            glob($dir . '/*.yaml') ?: [],
            glob($dir . '/*.yml') ?: [],
        );
        sort($files);
        $found = [];
        $seen = [];
        foreach ($files as $file) {
            $base = basename($file);
            if (!preg_match('/^(?P<version>\d{3,4})_(?P<slug>[a-z0-9_]+)\.(php|ya?ml)$/', $base, $m)) {
                throw new MigrationException('Migration filename must be NNN_slug.php or NNN_slug.yaml: ' . $base);
            }
            $version = $m['version'];
            if (isset($seen[$version])) {
                throw new MigrationException(sprintf(
                    'Duplicate migration version %s in %s (%s and %s)',
                    $version,
                    $directory,
                    $seen[$version],
                    $base,
                ));
            }
            $seen[$version] = $base;
            $loaded = str_ends_with($base, '.php')
                ? require $file
                : YamlMigration::fromFile($file);
            if (!$loaded instanceof Migration) {
                throw new MigrationException('Migration file must return a Migration: ' . $file);
            }
            if ($loaded->module() !== $module) {
                throw new MigrationException(
                    sprintf('Migration module mismatch in %s (got %s, expected %s)', $file, $loaded->module(), $module)
                );
            }
            if ($loaded->version() !== $version) {
                throw new MigrationException('Migration version must match filename: ' . $file);
            }
            $found[] = new DiscoveredMigration(
                $module,
                $version,
                $loaded->description(),
                $file,
                $loaded,
            );
        }

        return $found;
    }

    /**
     * Tables created by YAML schema files for this module (uninstall drop list).
     *
     * @return list<string>
     */
    public function ownedTables(string $moduleId): array
    {
        $names = [];
        foreach ($this->locateModules([$moduleId]) as $item) {
            if (!$item->migration instanceof OwnsTables) {
                continue;
            }
            foreach ($item->migration->ownedTables() as $table) {
                $names[$table] = true;
            }
        }

        return array_keys($names);
    }

    private function moduleDatabaseDir(string $id): string
    {
        foreach ($this->catalog->all() as $manifest) {
            if ($manifest->id === $id) {
                return $manifest->path . '/database';
            }
        }

        throw new MigrationException('Unknown module for migrations: ' . $id);
    }
}
