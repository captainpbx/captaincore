<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Exception\CrossTenantAccessException;
use CaptainPbx\CaptainCore\Database\Exception\DatabaseException;
use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\Tests\Database\Support\Harness;
use CaptainPbx\Tests\Database\Support\ProbeTables;
use CaptainPbx\Tests\Database\Support\RecordingAuditHook;
use PHPUnit\Framework\TestCase;

/** NOT IN, NOT LIKE, OR groups and grouped counts on paged filters, still scoped to one tenant. */
final class RecordsFilterTest extends TestCase
{
    public function testNegatedAndGroupedPredicatesAndCountsStayInTheTenant(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $a = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);
        $b = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);
        foreach (['1001', '1002', '2001', '2002', '3001'] as $name) {
            $a->insert(['name' => $name, 'secret' => 's']);
        }
        $b->insert(['name' => '1001', 'secret' => 's']);

        self::assertSame(3, $a->filterPageCount([['name', 'NOT IN', ['1001', '1002']]]));
        self::assertSame(3, $a->filterPageCount([['name', 'NOT LIKE', '1%']]));
        $or = [['', 'OR', [['name', 'LIKE', '1%'], ['name', '=', '3001']]]];
        self::assertSame(3, $a->filterPageCount($or));
        self::assertSame(['1001', '1002', '3001'], array_column($a->filterPage($or, 'name', 'ASC', 10, 0), 'name'));
        self::assertSame(['1001' => 1], $b->countBy('name', []));
        self::assertSame(2, array_sum($a->countBy('name', [['name', 'LIKE', '2%']])));
    }

    public function testTenantColumnInsideAnOrGroupIsRefused(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $a = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);

        $this->expectException(CrossTenantAccessException::class);
        $a->filterPageCount([['', 'OR', [['name', '=', 'x'], ['tenant_id', '=', Ulid::generate()]]]]);
    }

    public function testEmptyOrGroupIsRefused(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $a = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);

        $this->expectException(DatabaseException::class);
        $a->filterPageCount([['', 'OR', []]]);
    }
}
