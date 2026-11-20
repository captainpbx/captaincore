<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Bulk;

/**
 * One CSV column for Captain Bulk (friendly label ↔ technical key).
 */
final class BulkField
{
    /**
     * @param list<string> $recordTypes empty = all record types in the sheet
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly bool $required = false,
        public readonly array $recordTypes = [],
        public readonly string $help = '',
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'required' => $this->required,
            'record_types' => $this->recordTypes,
            'help' => $this->help,
        ];
    }
}
