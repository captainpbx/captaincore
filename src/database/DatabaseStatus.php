<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database;

use CaptainPbx\CaptainCore\Database\Migration\MigrationRunner;
use Throwable;

final class DatabaseStatus
{
    public function __construct(
        private readonly Connection $connection,
        private readonly MigrationRunner $migrations,
    ) {
    }

    /**
     * @return array{
     *     configured: bool,
     *     driver: string,
     *     connected: bool,
     *     identifier: string,
     *     isolation: string,
     *     table_kinds: list<string>,
     *     migrations_applied: int
     * }
     */
    public function toArray(): array
    {
        $connected = false;
        $applied = 0;
        if ($this->connection->isConfigured()) {
            $connected = $this->connection->ping();
            if ($connected) {
                try {
                    $applied = $this->migrations->appliedCount();
                } catch (Throwable) {
                    $applied = 0;
                }
            }
        }

        return [
            'configured' => $this->connection->isConfigured(),
            'driver' => $this->connection->driver(),
            'connected' => $connected,
            'identifier' => 'ulid-char26',
            'isolation' => 'shared_schema_tenant_id',
            'table_kinds' => ['SYSTEM', 'GLOBAL', 'TENANT'],
            'migrations_applied' => $applied,
        ];
    }
}
