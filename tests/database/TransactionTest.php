<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\TransactionManager;
use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\Tests\Database\Support\Harness;
use CaptainPbx\Tests\Database\Support\ProbeTables;
use CaptainPbx\Tests\Database\Support\RecordingAuditHook;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TransactionTest extends TestCase
{
    public function testRollbackRemovesUncommittedRows(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $records = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);
        $tx = new TransactionManager($harness->connection);

        try {
            $tx->run(function () use ($records): void {
                $records->insert(['name' => 'alice']);
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
        }

        self::assertSame([], $records->all());
    }

    public function testCommitPersistsRows(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $records = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);
        $tx = new TransactionManager($harness->connection);

        $id = $tx->run(fn (): string => $records->insert(['name' => 'bob']));
        self::assertNotNull($records->find($id));
    }
}
