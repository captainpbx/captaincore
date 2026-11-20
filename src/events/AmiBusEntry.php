<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

final readonly class AmiBusEntry
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $id,
        public string $event,
        public string $ts,
        public array $headers,
    ) {
    }
}
