<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module;

use InvalidArgumentException;

/**
 * Discovers module.json catalogs. Does not execute module backend PHP.
 */
final class ModuleCatalog
{
    /** @var list<ModuleManifest>|null */
    private ?array $manifests = null;

    public function __construct(
        private readonly string $modulesDirectory,
        private readonly ModuleManifestParser $parser,
        private readonly ModuleDependencyValidator $validator,
    ) {
    }

    /** Forget the scanned manifests, e.g. after a channel install added a module directory. */
    public function reload(): void
    {
        $this->manifests = null;
    }

    /**
     * @return list<ModuleManifest>
     */
    public function all(): array
    {
        if ($this->manifests === null) {
            $this->manifests = $this->scan();
            $this->validator->validate($this->manifests);
        }

        return $this->manifests;
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        $ids = array_map(static fn (ModuleManifest $m): string => $m->id, $this->all());
        sort($ids);

        return $ids;
    }

    /**
     * Modules allowed to boot (`"implemented": true` in module.json).
     *
     * @return list<ModuleManifest>
     */
    public function implemented(): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (ModuleManifest $m): bool => $m->implemented,
        ));
    }

    public function get(string $id): ModuleManifest
    {
        foreach ($this->all() as $manifest) {
            if ($manifest->id === $id) {
                return $manifest;
            }
        }

        throw new InvalidArgumentException('Unknown module: ' . $id);
    }

    /**
     * @return list<ModuleManifest>
     */
    private function scan(): array
    {
        $manifests = [];
        foreach (captain_module_dirs_in($this->modulesDirectory) as $dir) {
            if (is_file($dir . '/module.json')) {
                $manifests[] = $this->parser->parseFile($dir . '/module.json');
            }
        }
        usort($manifests, static fn (ModuleManifest $a, ModuleManifest $b): int => $a->id <=> $b->id);

        return $manifests;
    }
}
