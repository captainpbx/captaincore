<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Audit;

use CaptainPbx\CaptainCore\Database\TableKind;

final readonly class AuditEvent
{
    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function __construct(
        public string $action,
        public string $table,
        public TableKind $kind,
        public string $entityId,
        public ?string $tenantId,
        public ?array $before,
        public ?array $after,
    ) {
    }
}
