<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\Tests\Database\Support\Harness;
use CaptainPbx\Tests\Database\Support\ProbeTables;
use CaptainPbx\Tests\Database\Support\RecordingAuditHook;
use PHPUnit\Framework\TestCase;

final class AuditAndQueryLogTest extends TestCase
{
    public function testMutatingWriteInvokesAuditHookWithRedactedSecrets(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $audit = new RecordingAuditHook();
        $factory = new RecordsFactory($harness->connection, $audit, $harness->clock);
        $records = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);
        $records->insert(['name' => 'alice', 'secret' => 'plain-sip-password']);

        self::assertCount(1, $audit->events);
        self::assertSame('insert', $audit->events[0]->action);
        self::assertSame('[redacted]', $audit->events[0]->after['secret']);
        self::assertSame('alice', $audit->events[0]->after['name']);
    }

    public function testQueryLoggerNeverIncludesBoundValues(): void
    {
        $harness = Harness::sqlite(true);
        ProbeTables::install($harness->schema);
        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);
        $records = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);
        $records->insert(['name' => 'alice', 'secret' => 'must-not-appear-in-logs']);

        $joined = implode("\n", $harness->logger->entries());
        self::assertNotSame('', $joined);
        self::assertStringNotContainsString('must-not-appear-in-logs', $joined);
        self::assertStringContainsString(' bound]', $joined);
    }

    public function testForceDeleteInvokesAuditHook(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        $audit = new RecordingAuditHook();
        $factory = new RecordsFactory($harness->connection, $audit, $harness->clock);
        $records = $factory->tenant('probe_items', TenantContext::forTenant(Ulid::generate()), true);
        $id = $records->insert(['name' => 'alice', 'secret' => 'plain-sip-password']);
        $records->forceDelete($id);

        self::assertCount(2, $audit->events);
        self::assertSame('delete', $audit->events[1]->action);
        self::assertSame($id, $audit->events[1]->entityId);
        self::assertSame('[redacted]', $audit->events[1]->before['secret'] ?? null);
    }
}
