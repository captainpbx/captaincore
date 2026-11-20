<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Bulk;

/**
 * Friendly record type ↔ tenant table name.
 */
final class BulkRecordType
{
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $table,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'table' => $this->table,
        ];
    }
}
