<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

final class ImportMediaTargetRegistry
{
    /** @var array<string, ImportMediaTarget> */
    private array $targets = [];

    /** @param iterable<ImportMediaTarget> $targets */
    public function __construct(iterable $targets)
    {
        foreach ($targets as $target) {
            $kind = $target->kind();
            if (isset($this->targets[$kind])) {
                throw new \LogicException('Duplicate import media target: ' . $kind);
            }
            $this->targets[$kind] = $target;
        }
    }

    public function get(string $kind): ?ImportMediaTarget
    {
        return $this->targets[$kind] ?? null;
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
}
