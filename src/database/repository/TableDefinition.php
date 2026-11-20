<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Repository;

use CaptainPbx\CaptainCore\Database\TableKind;

final readonly class TableDefinition
{
    public function __construct(
        public string $name,
        public TableKind $kind,
        public bool $softDelete = false,
    ) {
    }
}
