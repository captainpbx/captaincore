<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Repository;

use CaptainPbx\CaptainCore\Database\Audit\AuditHook;
use CaptainPbx\CaptainCore\Database\Clock;
use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\Exception\MissingTenantContextException;
use CaptainPbx\CaptainCore\Database\TableKind;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

final class RecordsFactory
{
    public function __construct(
        private readonly Connection $connection,
        private readonly AuditHook $audit,
        private readonly Clock $clock,
    ) {
    }

    public function open(TableDefinition $table, ?TenantContext $context = null): Records
    {
        if ($table->kind === TableKind::TENANT && $context === null) {
            throw MissingTenantContextException::forTable($table->name);
        }

        return new Records($this->connection, $table, $context, $this->audit, $this->clock);
    }

    public function tenant(string $tableName, TenantContext $context, bool $softDelete = false): Records
    {
        return $this->open(new TableDefinition($tableName, TableKind::TENANT, $softDelete), $context);
    }

    public function system(string $tableName, bool $softDelete = false): Records
    {
        return $this->open(new TableDefinition($tableName, TableKind::SYSTEM, $softDelete), TenantContext::system());
    }

    public function global(string $tableName, bool $softDelete = false): Records
    {
        return $this->open(new TableDefinition($tableName, TableKind::GLOBAL, $softDelete), TenantContext::system());
    }
}
