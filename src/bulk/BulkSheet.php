<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Bulk;

/**
 * Operator-facing CSV sheet for one DataPack (tenant tables only).
 */
final class BulkSheet
{
    /**
     * @param list<BulkRecordType> $recordTypes
     * @param list<BulkField> $fields
     */
    public function __construct(
        public readonly string $packId,
        public readonly string $label,
        public readonly array $recordTypes,
        public readonly array $fields,
        public readonly string $help = '',
    ) {
    }

    /** @return list<string> */
    public function tables(): array
    {
        return array_map(static fn (BulkRecordType $t): string => $t->table, $this->recordTypes);
    }

    public function recordTypeById(string $id): ?BulkRecordType
    {
        foreach ($this->recordTypes as $type) {
            if ($type->id === $id || $type->label === $id || $type->table === $id) {
                return $type;
            }
        }

        return null;
    }

    public function recordTypeByTable(string $table): ?BulkRecordType
    {
        foreach ($this->recordTypes as $type) {
            if ($type->table === $table) {
                return $type;
            }
        }

        return null;
    }

    public function fieldByLabel(string $label): ?BulkField
    {
        foreach ($this->fields as $field) {
            if ($field->label === $label || $field->key === $label) {
                return $field;
            }
        }

        return null;
    }

    public function fieldByKey(string $key): ?BulkField
    {
        foreach ($this->fields as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'pack_id' => $this->packId,
            'label' => $this->label,
            'help' => $this->help,
            'record_types' => array_map(static fn (BulkRecordType $t): array => $t->toArray(), $this->recordTypes),
            'fields' => array_map(static fn (BulkField $f): array => $f->toArray(), $this->fields),
            'tables' => $this->tables(),
        ];
    }
}
