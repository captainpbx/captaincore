<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Importing;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Importing\ImportMode;
use CaptainPbx\CaptainCore\Importing\ImportOutcome;
use CaptainPbx\CaptainCore\Importing\ImportRefs;
use CaptainPbx\CaptainCore\Importing\ImportTarget;
use CaptainPbx\CaptainCore\Tenancy\CurrentTenant;
use CaptainPbx\Tests\Support\ApiTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

abstract class ImportTargetHttpContractTestCase extends ApiTestCase
{
    protected TenantContext $ctxA;

    protected TenantContext $ctxB;

    protected string $csrf = '';

    abstract protected function target(): ImportTarget;

    /** @return array<string, mixed> */
    abstract protected function sampleRecord(): array;

    /** @return array<string, mixed> */
    abstract protected function otherTenantRecord(): array;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createPlatformAdmin();
        $login = $this->login('admin', 'correct-horse-battery');
        $csrf = (string) ($login['csrf'] ?? $this->csrfToken());
        $suffix = substr(bin2hex(random_bytes(3)), 0, 6);
        $a = $this->api('POST', '/api/v1/tenants', [
            'name' => 'Imp A ' . $suffix,
            'slug' => 'impa-' . $suffix,
        ], [], $csrf);
        $csrf = (string) $a['csrf'];
        $b = $this->api('POST', '/api/v1/tenants', [
            'name' => 'Imp B ' . $suffix,
            'slug' => 'impb-' . $suffix,
        ], [], $csrf);
        $csrf = (string) $b['csrf'];
        $this->ctxA = TenantContext::forTenant((string) $a['tenant']['id']);
        $this->ctxB = TenantContext::forTenant((string) $b['tenant']['id']);
        $selected = $this->api('POST', '/api/v1/tenants/select', ['tenant_id' => $a['tenant']['id']], [], $csrf);
        $this->csrf = (string) $selected['csrf'];
        $this->bindBrowserSession($this->ctxA);
        $this->prepare($this->ctxA, $this->ctxB);
    }

    private function bindBrowserSession(TenantContext $ctx): void
    {
        $stack = static::getContainer()->get(RequestStack::class);
        $req = Request::create('/');
        $last = $this->client->getRequest();
        if ($last->hasSession()) {
            $req->setSession($last->getSession());
        }
        $req->attributes->set(CurrentTenant::ATTRIBUTE, $ctx);
        $stack->push($req);
    }

    protected function prepare(TenantContext $a, TenantContext $b): void
    {
    }

    public function testValidateHasNoSideEffects(): void
    {
        $target = $this->target();
        $record = $this->sampleRecord();
        $issues = $target->validate($this->ctxA, $record, new ImportRefs());
        self::assertIsArray($issues);
        self::assertNull($target->findExisting($this->ctxA, $target->naturalKey($record)));
    }

    public function testUpsertIsIdempotentOnNaturalKey(): void
    {
        $target = $this->target();
        $record = $this->sampleRecord();
        $refs = new ImportRefs();
        $first = $target->upsert($this->ctxA, $record, ImportMode::Replace, $refs);
        self::assertSame(ImportOutcome::CREATED, $first->action);
        $second = $target->upsert($this->ctxA, $record, ImportMode::Replace, $refs);
        self::assertContains($second->action, [ImportOutcome::UNCHANGED, ImportOutcome::UPDATED]);
        self::assertSame($first->id, $second->id);
        $found = $target->findExisting($this->ctxA, $target->naturalKey($record));
        self::assertNotNull($found);
        self::assertSame($first->id, $found->id);
    }

    public function testUpdateSnapshotRestoreCompare(): void
    {
        $target = $this->target();
        $record = $this->sampleRecord();
        $refs = new ImportRefs();
        $created = $target->upsert($this->ctxA, $record, ImportMode::CreateOnly, $refs);
        $updated = $record;
        $updated['_mark'] = 'after';
        $target->upsert($this->ctxA, $updated, ImportMode::Replace, $refs);
        $snap = $target->snapshot($this->ctxA, $created->id);
        $again = $updated;
        $again['_mark'] = 'later';
        $target->upsert($this->ctxA, $again, ImportMode::Replace, $refs);
        $target->restore($this->ctxA, $created->id, $snap);
        self::assertSame($this->stable($snap), $this->stable($target->snapshot($this->ctxA, $created->id)));
    }

    public function testCreateRemoveGone(): void
    {
        $target = $this->target();
        $record = $this->sampleRecord();
        $created = $target->upsert($this->ctxA, $record, ImportMode::CreateOnly, new ImportRefs());
        $target->remove($this->ctxA, $created->id);
        self::assertNull($target->findExisting($this->ctxA, $target->naturalKey($record)));
    }

    public function testTenantIsolation(): void
    {
        $target = $this->target();
        $refs = new ImportRefs();
        $created = $target->upsert($this->ctxA, $this->sampleRecord(), ImportMode::CreateOnly, $refs);
        self::assertNull($target->findExisting($this->ctxB, $target->naturalKey($this->sampleRecord())));
        $target->upsert($this->ctxB, $this->otherTenantRecord(), ImportMode::CreateOnly, $refs);
        $stillA = $target->findExisting($this->ctxA, $target->naturalKey($this->sampleRecord()));
        self::assertNotNull($stillA);
        self::assertSame($created->id, $stillA->id);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function stable(array $row): array
    {
        unset($row['created_at'], $row['updated_at'], $row['deleted_at']);

        return $row;
    }
}
