<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

final class DataPackVerifyReport
{
    /**
     * @param list<string> $errors
     */
    public function __construct(
        public readonly bool $ok = true,
        public readonly int $rows = 0,
        public readonly array $errors = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['ok' => $this->ok, 'rows' => $this->rows, 'errors' => $this->errors];
    }
}
