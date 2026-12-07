<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

final readonly class ImportRecord
{
    /**
     * Captain-shaped payload (same field names as the owning module create API).
     *
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public string $kind,
        public string $sourceKey,
        public string $naturalKey,
        public array $payload,
    ) {
    }
}
