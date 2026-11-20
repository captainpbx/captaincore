<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

use CaptainPbx\CaptainCore\Module\ModuleManager;

/**
 * Discovers DataPack contributors. Only packs whose owning module is installed
 * (enabled) are offered for Vault backup scope and Bulk CSV - avoids exporting
 * tables that do not exist yet (e.g. callingpolicy available but not installed).
 */
final class DataPackCatalog
{
    /** @var list<DataPackContributor> */
    private array $sorted;

    /** @param iterable<DataPackContributor> $contributors */
    public function __construct(
        iterable $contributors,
        private readonly ModuleManager $modules,
    ) {
        $list = [];
        foreach ($contributors as $c) {
            $list[] = $c;
        }
        usort($list, static fn (DataPackContributor $a, DataPackContributor $b): int => $a->priority() <=> $b->priority());
        $this->sorted = $list;
    }

    /** @return list<DataPackContributor> */
    public function all(): array
    {
        return $this->available();
    }

    /** @return list<DataPackContributor> every tagged contributor (including uninstalled modules) */
    public function allRegistered(): array
    {
        return $this->sorted;
    }

    public function get(string $id): ?DataPackContributor
    {
        foreach ($this->available() as $c) {
            if ($c->id() === $id) {
                return $c;
            }
        }

        return null;
    }

    /**
     * @param list<string>|null $ids null = all installed packs
     * @return list<DataPackContributor>
     */
    public function resolve(?array $ids): array
    {
        $available = $this->available();
        if ($ids === null || $ids === []) {
            return $available;
        }
        $want = array_fill_keys($ids, true);
        $out = [];
        foreach ($available as $c) {
            if (isset($want[$c->id()])) {
                $out[] = $c;
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function publicList(): array
    {
        $out = [];
        foreach ($this->available() as $c) {
            $out[] = [
                'id' => $c->id(),
                'label' => $c->label(),
                'priority' => $c->priority(),
                'capabilities' => $c->capabilities(),
                'module' => $this->moduleIdFor($c),
            ];
        }

        return $out;
    }

    /** @return list<DataPackContributor> */
    private function available(): array
    {
        $out = [];
        foreach ($this->sorted as $c) {
            if ($this->modules->isEnabled($this->moduleIdFor($c))) {
                $out[] = $c;
            }
        }

        return $out;
    }

    private function moduleIdFor(DataPackContributor $contributor): string
    {
        $class = $contributor::class;
        if (preg_match('/^CaptainPbx\\\\Modules\\\\([^\\\\]+)\\\\/', $class, $m) === 1) {
            return strtolower($m[1]);
        }

        return $contributor->id();
    }
}
