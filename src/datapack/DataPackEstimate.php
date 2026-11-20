<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

final class DataPackEstimate
{
    public function __construct(
        public readonly int $rows = 0,
        public readonly int $bytes = 0,
        public readonly string $summary = '',
    ) {
    }

    /** @return array{rows: int, bytes: int, summary: string} */
    public function toArray(): array
    {
        return ['rows' => $this->rows, 'bytes' => $this->bytes, 'summary' => $this->summary];
    }
}
