<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

final readonly class CelRow
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public string $eventType,
        public string $uniqueid,
        public string $linkedid,
        public string $cidNum,
        public string $exten,
        public string $channame,
        public string $accountcode,
        public string $eventtime,
        public array $raw,
    ) {
    }
}
