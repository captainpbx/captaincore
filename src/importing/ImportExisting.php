<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

final readonly class ImportExisting
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(
        public string $id,
        public array $values,
    ) {
    }
}
