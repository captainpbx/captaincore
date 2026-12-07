<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

final class ImportTargetRegistry
{
    /** @var array<string, ImportTarget> */
    private array $targets = [];

    /** @param iterable<ImportTarget> $targets */
    public function __construct(iterable $targets)
    {
        foreach ($targets as $target) {
            $kind = $target->kind();
            if (isset($this->targets[$kind])) {
                throw new \LogicException('Duplicate import target: ' . $kind);
            }
            $this->targets[$kind] = $target;
        }
    }

    public function get(string $kind): ?ImportTarget
    {
        return $this->targets[$kind] ?? null;
    }

    public function require(string $kind): ImportTarget
    {
        $target = $this->get($kind);
        if ($target === null) {
            throw new \InvalidArgumentException('Unknown import kind: ' . $kind);
        }

        return $target;
    }

    public function has(string $kind): bool
    {
        return isset($this->targets[$kind]);
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_keys($this->targets);
    }

    /**
     * Targets in dependency order (depended-on kinds first).
     *
     * @return list<ImportTarget>
     */
    public function ordered(): array
    {
        $visiting = [];
        $visited = [];
        $out = [];
        foreach (array_keys($this->targets) as $kind) {
            $this->visit($kind, $visiting, $visited, $out);
        }

        return $out;
    }

    /**
     * @param array<string, true> $visiting
     * @param array<string, true> $visited
     * @param list<ImportTarget> $out
     */
    private function visit(string $kind, array &$visiting, array &$visited, array &$out): void
    {
        if (isset($visited[$kind])) {
            return;
        }
        if (isset($visiting[$kind])) {
            throw new \LogicException('Import target dependency cycle: ' . $kind);
        }
        $target = $this->targets[$kind] ?? null;
        if ($target === null) {
            return;
        }
        $visiting[$kind] = true;
        foreach ($target->dependsOn() as $dep) {
            $this->visit($dep, $visiting, $visited, $out);
        }
        unset($visiting[$kind]);
        $visited[$kind] = true;
        $out[] = $target;
    }
}
