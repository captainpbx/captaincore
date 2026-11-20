<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Schema;

final readonly class Column
{
    public function __construct(
        public string $name,
        public string $type,
        public bool $nullable = false,
        public ?int $length = null,
        public bool $primary = false,
    ) {
    }

    public function asNullable(): self
    {
        return new self($this->name, $this->type, true, $this->length, $this->primary);
    }
}
