<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

final class ImportBulkTargetRegistry
{
    /** @var array<string, ImportBulkTarget> */
    private array $targets = [];

    /** @param iterable<ImportBulkTarget> $targets */
    public function __construct(iterable $targets)
    {
        foreach ($targets as $target) {
            $kind = $target->kind();
            if (isset($this->targets[$kind])) {
                throw new \LogicException('Duplicate bulk import target: ' . $kind);
            }
            $this->targets[$kind] = $target;
        }
    }

    public function get(string $kind): ?ImportBulkTarget
    {
        return $this->targets[$kind] ?? null;
    }
}
