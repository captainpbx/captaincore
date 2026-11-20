<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module;

use RuntimeException;

/**
 * Validates module.json dependency DAG. Catalogs must be acyclic even when unimplemented.
 */
final class ModuleDependencyValidator
{
    /**
     * @param list<ModuleManifest> $manifests
     */
    public function validate(array $manifests): void
    {
        $byId = [];
        foreach ($manifests as $manifest) {
            if (isset($byId[$manifest->id])) {
                throw new RuntimeException('Duplicate module id: ' . $manifest->id);
            }
            $byId[$manifest->id] = $manifest;
        }

        foreach ($manifests as $manifest) {
            foreach ($manifest->depends as $dep) {
                if (!isset($byId[$dep])) {
                    throw new RuntimeException(
                        sprintf('Module "%s" depends on missing module "%s"', $manifest->id, $dep)
                    );
                }
            }
        }

        $state = [];
        foreach ($manifests as $manifest) {
            $this->visit($manifest->id, $byId, $state, []);
        }
    }

    /**
     * Dependency-first order (framework migrations should still run before this list).
     *
     * @param list<ModuleManifest> $manifests
     * @return list<string>
     */
    public function sortedIds(array $manifests): array
    {
        $this->validate($manifests);
        $byId = [];
        foreach ($manifests as $manifest) {
            $byId[$manifest->id] = $manifest;
        }
        $state = [];
        $order = [];
        foreach ($manifests as $manifest) {
            $this->collect($manifest->id, $byId, $state, $order);
        }

        return $order;
    }

    /**
     * @param array<string, ModuleManifest> $byId
     * @param array<string, int> $state  0=visiting, 1=done
     * @param list<string> $stack
     */
    private function visit(string $id, array $byId, array &$state, array $stack): void
    {
        if (($state[$id] ?? null) === 1) {
            return;
        }
        if (($state[$id] ?? null) === 0) {
            throw new RuntimeException('Circular module dependency: ' . implode(' -> ', [...$stack, $id]));
        }
        $state[$id] = 0;
        $stack[] = $id;
        foreach ($byId[$id]->depends as $dep) {
            $this->visit($dep, $byId, $state, $stack);
        }
        $state[$id] = 1;
    }

    /**
     * @param array<string, ModuleManifest> $byId
     * @param array<string, int> $state
     * @param list<string> $order
     */
    private function collect(string $id, array $byId, array &$state, array &$order): void
    {
        if (($state[$id] ?? null) === 1) {
            return;
        }
        $state[$id] = 0;
        foreach ($byId[$id]->depends as $dep) {
            $this->collect($dep, $byId, $state, $order);
        }
        $state[$id] = 1;
        $order[] = $id;
    }
}
