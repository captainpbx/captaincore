<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module;

use RuntimeException;

/**
 * Boots every module whose manifest is marked implemented.
 */
final class ModuleLoader
{
    /** @var list<string> */
    private array $bootedIds = [];

    public function __construct(
        private readonly ModuleCatalog $catalog,
    ) {
    }

    /**
     * @return list<string>
     */
    public function discoveredIds(): array
    {
        return $this->catalog->ids();
    }

    public function isModuleLoadingEnabled(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    public function bootedIds(): array
    {
        return $this->bootedIds;
    }

    /**
     * @return list<string> IDs that were booted
     */
    public function load(): array
    {
        $this->bootedIds = [];
        foreach ($this->catalog->implemented() as $manifest) {
            $this->bootOne($manifest);
            $this->bootedIds[] = $manifest->id;
        }

        return $this->bootedIds;
    }

    private function bootOne(ModuleManifest $manifest): void
    {
        $backend = $manifest->path . '/backend';
        if (!is_dir($backend)) {
            throw new RuntimeException('Implemented module missing backend/: ' . $manifest->id);
        }

        $entry = $backend . '/Module.php';
        if (!is_file($entry)) {
            throw new RuntimeException(
                'Implemented module "' . $manifest->id . '" has no backend/Module.php'
            );
        }

        require_once $entry;
    }
}
