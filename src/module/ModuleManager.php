<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module;

use CaptainPbx\CaptainCore\Database\Migration\MigrationRunner;
use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Schema\Schema;
use CaptainPbx\CaptainCore\Http\ConflictException;
use CaptainPbx\CaptainCore\Http\NotFoundException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Install / uninstall / enable / disable / upgrade. Schema always through Framework
 * migrations in that module's Database/ folder - never PDO in the module.
 */
final class ModuleManager
{
    public const STATUS_INSTALLED = 'installed';
    public const STATUS_DISABLED = 'disabled';

    /** Platform pack: identity + chrome. Feature modules (asterisk, extensions, cdr, audit, settings) can disable. */
    /** @var list<string> */
    public const ALWAYS_ON = ['core', 'auth', 'tenants', 'users', 'system', 'systemwatch', 'endpointwatch', 'asterisk', 'apitokens', 'portal', 'onboarding'];

    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly ModuleDependencyValidator $validator,
        private readonly MigrationRunner $migrations,
        private readonly RecordsFactory $factory,
        private readonly Schema $schema,
        /** @var iterable<ModuleInstallListener> */
        #[AutowireIterator('captain.module_install_listener')]
        private readonly iterable $installListeners = [],
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $out = [];
        foreach ($this->validator->sortedIds($this->catalog->all()) as $id) {
            $out[] = $this->describe($id);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(string $id): array
    {
        $manifest = $this->catalog->get($id);
        $row = $this->row($id);
        $schema = $this->migrations->schemaFor($id);
        $pending = 0;
        foreach ($schema as $item) {
            if (!$item['applied']) {
                $pending++;
            }
        }
        $status = 'available';
        if ($row !== null) {
            $status = (string) $row['status'];
        }
        if (!$manifest->implemented) {
            $status = 'unavailable';
        }
        $installedVersion = $row !== null ? (string) $row['package_version'] : null;

        return [
            'id' => $manifest->id,
            'name' => $manifest->name,
            'description' => $manifest->description,
            'package_version' => $manifest->version,
            'installed_version' => $installedVersion,
            'implemented' => $manifest->implemented,
            'core' => $manifest->core,
            'depends' => $manifest->depends,
            'always_on' => in_array($id, self::ALWAYS_ON, true) || $manifest->core,
            'status' => $status,
            'enabled' => $status === self::STATUS_INSTALLED,
            'pending_migrations' => $pending,
            'schema' => $schema,
            'can_install' => $manifest->implemented && $row === null,
            'can_upgrade' => $row !== null && (
                $pending > 0
                || ($installedVersion !== null && version_compare($manifest->version, $installedVersion, '>'))
            ),
            'can_enable' => $row !== null && $status === self::STATUS_DISABLED,
            'can_disable' => $row !== null && $status === self::STATUS_INSTALLED && !in_array($id, self::ALWAYS_ON, true) && !$manifest->core,
            'can_uninstall' => $row !== null && !in_array($id, self::ALWAYS_ON, true) && !$manifest->core && !$this->hasInstalledDependent($id),
            'menu_category' => $this->menuCategory($manifest),
        ];
    }

    /**
     * @return list<array{id: string, label: string, order: int}>
     */
    public function menuCategories(): array
    {
        return $this->catalog->get('core')->menuCategories;
    }

    private function menuCategory(ModuleManifest $manifest): string
    {
        $pick = null;
        foreach ($manifest->menu as $item) {
            if ($pick === null || $item->order < $pick->order) {
                $pick = $item;
            }
        }
        if ($pick !== null && $pick->category !== '') {
            return $pick->category;
        }
        if ($manifest->id === 'system' || $manifest->id === 'systemwatch') {
            return 'system';
        }

        return $manifest->core || in_array($manifest->id, self::ALWAYS_ON, true) ? 'platform' : 'other';
    }

    /**
     * @return array<string, mixed>
     */
    public function install(string $id): array
    {
        $manifest = $this->requireImplemented($id);
        if ($this->row($id) !== null) {
            throw new ConflictException('Module already installed: ' . $id);
        }
        foreach ($manifest->depends as $dep) {
            if (!$this->isEnabled($dep)) {
                throw new ConflictException('Install dependency first: ' . $dep);
            }
        }
        $applied = $this->migrations->migrateModule($id);
        $this->factory->system(MigrationRunner::MODULES_TABLE)->insert([
            'module_id' => $id,
            'status' => self::STATUS_INSTALLED,
            'package_version' => $manifest->version,
        ]);
        foreach ($this->installListeners as $listener) {
            try {
                $listener->moduleInstalled($id);
            } catch (\Throwable) {
                // A listener failing (e.g. role seeding) must not undo a completed install.
            }
        }

        return ['applied' => $applied, 'module' => $this->describe($id)];
    }

    /**
     * @return array<string, mixed>
     */
    public function upgrade(string $id): array
    {
        $manifest = $this->requireImplemented($id);
        $row = $this->row($id);
        if ($row === null) {
            throw new ConflictException('Install the module before upgrade: ' . $id);
        }
        $applied = $this->migrations->migrateModule($id);
        $this->factory->system(MigrationRunner::MODULES_TABLE)->update((string) $row['id'], [
            'package_version' => $manifest->version,
        ]);

        return ['applied' => $applied, 'module' => $this->describe($id)];
    }

    /**
     * Record the active package version after a channel apply / rollback.
     * Migrations still come from the live catalog; the version string is the channel package.
     *
     * @return array<string, mixed>
     */
    public function recordPackageVersion(string $id, string $version): array
    {
        $this->requireImplemented($id);
        $row = $this->row($id);
        if ($row === null) {
            throw new ConflictException('Install the module before recording a package version: ' . $id);
        }
        $applied = $this->migrations->migrateModule($id);
        $this->factory->system(MigrationRunner::MODULES_TABLE)->update((string) $row['id'], [
            'package_version' => $version,
        ]);

        return ['applied' => $applied, 'module' => $this->describe($id)];
    }

    /**
     * Drop this module's tables, forget its schema versions, remove the registry row.
     * Data is destroyed. Platform pack cannot be uninstalled. Dependents must be uninstalled first.
     *
     * @return array<string, mixed>
     */
    public function uninstall(string $id): array
    {
        $manifest = $this->catalog->get($id);
        if ($manifest->core || in_array($id, self::ALWAYS_ON, true)) {
            throw new ConflictException('This module cannot be uninstalled: ' . $id);
        }
        $row = $this->row($id);
        if ($row === null) {
            throw new NotFoundException('Module is not installed: ' . $id);
        }
        if ($this->hasInstalledDependent($id)) {
            throw new ConflictException('Uninstall modules that depend on "' . $id . '" first');
        }
        $tables = $this->migrations->ownedTables($id);
        $forgotten = $this->migrations->forgetModule($id);
        $this->factory->system(MigrationRunner::MODULES_TABLE)->delete((string) $row['id']);
        foreach (array_reverse($tables) as $table) {
            $this->schema->dropIfExists($table);
        }

        return [
            'dropped' => $tables,
            'forgotten' => $forgotten,
            'module' => $this->describe($id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function enable(string $id): array
    {
        $manifest = $this->requireImplemented($id);
        $row = $this->row($id);
        if ($row === null) {
            throw new ConflictException('Install the module first: ' . $id);
        }
        foreach ($manifest->depends as $dep) {
            if (!$this->isEnabled($dep)) {
                throw new ConflictException('Enable dependency first: ' . $dep);
            }
        }
        $this->factory->system(MigrationRunner::MODULES_TABLE)->update((string) $row['id'], [
            'status' => self::STATUS_INSTALLED,
        ]);

        return ['module' => $this->describe($id)];
    }

    /**
     * @return array<string, mixed>
     */
    public function disable(string $id): array
    {
        $manifest = $this->catalog->get($id);
        if ($manifest->core || in_array($id, self::ALWAYS_ON, true)) {
            throw new ConflictException('This module cannot be disabled: ' . $id);
        }
        $row = $this->row($id);
        if ($row === null) {
            throw new NotFoundException('Module is not installed: ' . $id);
        }
        foreach ($this->catalog->all() as $other) {
            if (!$this->isEnabled($other->id)) {
                continue;
            }
            if (in_array($id, $other->depends, true)) {
                throw new ConflictException(sprintf('"%s" is required by enabled module "%s"', $id, $other->id));
            }
        }
        $this->factory->system(MigrationRunner::MODULES_TABLE)->update((string) $row['id'], [
            'status' => self::STATUS_DISABLED,
        ]);

        return ['module' => $this->describe($id)];
    }

    public function isEnabled(string $id): bool
    {
        $row = $this->row($id);
        if ($row === null) {
            return false;
        }

        return (string) $row['status'] === self::STATUS_INSTALLED;
    }

    private function hasInstalledDependent(string $id): bool
    {
        foreach ($this->catalog->all() as $other) {
            if ($other->id === $id || $this->row($other->id) === null) {
                continue;
            }
            if (in_array($id, $other->depends, true)) {
                return true;
            }
        }

        return false;
    }

    public function isApiOpen(string $id): bool
    {
        if (in_array($id, self::ALWAYS_ON, true)) {
            return true;
        }
        try {
            if ($this->catalog->get($id)->core) {
                return true;
            }
        } catch (\InvalidArgumentException) {
            return false;
        }

        return $this->isEnabled($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(string $id): ?array
    {
        try {
            $rows = $this->factory->system(MigrationRunner::MODULES_TABLE)->where(['module_id' => $id]);
        } catch (\Throwable) {
            return null;
        }

        return $rows[0] ?? null;
    }

    private function requireImplemented(string $id): ModuleManifest
    {
        $manifest = $this->catalog->get($id);
        if (!$manifest->implemented) {
            throw new ConflictException('Module is not implemented on this appliance: ' . $id);
        }

        return $manifest;
    }
}
