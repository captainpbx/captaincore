<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

final readonly class DomainEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $tenantId,
        public string $source,
        public ?int $celRowId,
        public string $ts,
        public array $payload,
    ) {
    }
}
