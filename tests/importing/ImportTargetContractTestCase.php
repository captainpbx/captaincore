<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Importing;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\CaptainCore\Importing\ImportMode;
use CaptainPbx\CaptainCore\Importing\ImportOutcome;
use CaptainPbx\CaptainCore\Importing\ImportRefs;
use CaptainPbx\CaptainCore\Importing\ImportTarget;
use PHPUnit\Framework\TestCase;

abstract class ImportTargetContractTestCase extends TestCase
{
    abstract protected function target(): ImportTarget;

    /** @return array<string, mixed> */
    abstract protected function sampleRecord(): array;

    /** @return array<string, mixed> */
    abstract protected function otherTenantRecord(): array;

    protected function tenantA(): TenantContext
    {
        return TenantContext::forTenant(Ulid::generate());
    }

    protected function tenantB(): TenantContext
    {
        return TenantContext::forTenant(Ulid::generate());
    }

    public function testValidateHasNoSideEffects(): void
    {
        $target = $this->target();
        $tenant = $this->tenantA();
        $record = $this->sampleRecord();
        $refs = new ImportRefs();
        $issues = $target->validate($tenant, $record, $refs);
        self::assertIsArray($issues);
        self::assertNull($target->findExisting($tenant, $target->naturalKey($record)));
    }

    public function testUpsertIsIdempotentOnNaturalKey(): void
    {
        $target = $this->target();
        $tenant = $this->tenantA();
        $record = $this->sampleRecord();
        $refs = new ImportRefs();
        $first = $target->upsert($tenant, $record, ImportMode::Replace, $refs);
        self::assertSame(ImportOutcome::CREATED, $first->action);
        $second = $target->upsert($tenant, $record, ImportMode::Replace, $refs);
        self::assertContains($second->action, [ImportOutcome::UNCHANGED, ImportOutcome::UPDATED]);
        self::assertSame($first->id, $second->id);
        $found = $target->findExisting($tenant, $target->naturalKey($record));
        self::assertNotNull($found);
        self::assertSame($first->id, $found->id);
    }

    public function testUpdateSnapshotRestoreCompare(): void
    {
        $target = $this->target();
        $tenant = $this->tenantA();
        $record = $this->sampleRecord();
        $refs = new ImportRefs();
        $created = $target->upsert($tenant, $record, ImportMode::CreateOnly, $refs);
        $updated = $record;
        $updated['_mark'] = 'after';
        $target->upsert($tenant, $updated, ImportMode::Replace, $refs);
        $snap = $target->snapshot($tenant, $created->id);
        self::assertSame('after', $snap['_mark'] ?? null);
        $again = $updated;
        $again['_mark'] = 'later';
        $target->upsert($tenant, $again, ImportMode::Replace, $refs);
        self::assertSame('later', $target->snapshot($tenant, $created->id)['_mark'] ?? null);
        $target->restore($tenant, $created->id, $snap);
        self::assertSame($snap, $target->snapshot($tenant, $created->id));
    }

    public function testCreateRemoveGone(): void
    {
        $target = $this->target();
        $tenant = $this->tenantA();
        $record = $this->sampleRecord();
        $refs = new ImportRefs();
        $created = $target->upsert($tenant, $record, ImportMode::CreateOnly, $refs);
        $target->remove($tenant, $created->id);
        self::assertNull($target->findExisting($tenant, $target->naturalKey($record)));
    }

    public function testTenantIsolation(): void
    {
        $target = $this->target();
        $a = $this->tenantA();
        $b = $this->tenantB();
        $record = $this->sampleRecord();
        $other = $this->otherTenantRecord();
        $refs = new ImportRefs();
        $created = $target->upsert($a, $record, ImportMode::CreateOnly, $refs);
        self::assertNull($target->findExisting($b, $target->naturalKey($record)));
        $target->upsert($b, $other, ImportMode::CreateOnly, $refs);
        $stillA = $target->findExisting($a, $target->naturalKey($record));
        self::assertNotNull($stillA);
        self::assertSame($created->id, $stillA->id);
    }
}
