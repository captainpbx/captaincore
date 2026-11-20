<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Exception\CrossTenantAccessException;
use CaptainPbx\CaptainCore\Database\Exception\MissingTenantContextException;
use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\Tests\Database\Support\Harness;
use CaptainPbx\Tests\Database\Support\ProbeTables;
use CaptainPbx\Tests\Database\Support\RecordingAuditHook;
use PHPUnit\Framework\TestCase;

final class RecordsTenantIsolationTest extends TestCase
{
    public function testSameVisibleNameIsAllowedInTwoTenantsAndQueriesStayScoped(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $audit = new RecordingAuditHook();
        $factory = new RecordsFactory($harness->connection, $audit, $harness->clock);

        $tenantA = TenantContext::forTenant(Ulid::generate());
        $tenantB = TenantContext::forTenant(Ulid::generate());
        $a = $factory->tenant('probe_items', $tenantA, true);
        $b = $factory->tenant('probe_items', $tenantB, true);

        $idA = $a->insert(['name' => '1001', 'secret' => 'sip-secret-a']);
        $idB = $b->insert(['name' => '1001', 'secret' => 'sip-secret-b']);

        self::assertNotSame($idA, $idB);
        self::assertCount(1, $a->all());
        self::assertCount(1, $b->all());
        self::assertSame('1001', $a->find($idA)['name']);
        self::assertNull($a->find($idB));
        self::assertNull($b->find($idA));
        self::assertSame($idA, $a->where(['name' => '1001'])[0]['id']);
        self::assertNotSame($idA, $b->where(['name' => '1001'])[0]['id']);
    }

    public function testMissingTenantContextFailsClosed(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);

        $this->expectException(MissingTenantContextException::class);
        $factory->open(new \CaptainPbx\CaptainCore\Database\Repository\TableDefinition(
            'probe_items',
            \CaptainPbx\CaptainCore\Database\TableKind::TENANT,
            true,
        ));
    }

    public function testCallerCannotPassTenantIdToChangeScope(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $ctx = TenantContext::forTenant(Ulid::generate());
        $records = $factory->tenant('probe_items', $ctx, true);

        $this->expectException(CrossTenantAccessException::class);
        $records->where(['tenant_id' => Ulid::generate()]);
    }

    public function testMismatchedTenantIdOnInsertIsRejected(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $ctx = TenantContext::forTenant(Ulid::generate());
        $records = $factory->tenant('probe_items', $ctx, true);

        $this->expectException(CrossTenantAccessException::class);
        $records->insert(['name' => '1001', 'tenant_id' => Ulid::generate()]);
    }

    public function testSoftDeleteHidesRowFromFind(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $records = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);
        $id = $records->insert(['name' => 'gone']);
        $records->delete($id);
        self::assertNull($records->find($id));
        self::assertSame([], $records->all());
    }

    public function testSystemTableWorksWithoutCustomerTenant(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $flags = $factory->system('probe_flags');
        $id = $flags->insert(['key' => 'feature', 'value' => 'on']);
        self::assertNotNull($flags->find($id));
        self::assertSame('on', $flags->where(['key' => 'feature'])[0]['value']);
    }
}
