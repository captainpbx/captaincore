<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Exception\InvalidTableDefinitionException;
use CaptainPbx\CaptainCore\Database\Schema\Blueprint;
use CaptainPbx\CaptainCore\Database\TableKind;
use CaptainPbx\Tests\Database\Support\Harness;
use CaptainPbx\Tests\Database\Support\ProbeTables;
use PHPUnit\Framework\TestCase;

final class SchemaTableKindTest extends TestCase
{
    public function testSystemTableCannotHaveTenantId(): void
    {
        $this->expectException(InvalidTableDefinitionException::class);
        $this->expectExceptionMessage('must not have tenant_id');

        $harness = Harness::sqlite(false);
        $harness->schema->create('probe_bad', TableKind::SYSTEM, function (Blueprint $table): void {
            $table->ulidPrimary();
            $table->ulid('tenant_id');
            $table->string('name');
        });
    }

    public function testTenantUniqueMustIncludeTenantId(): void
    {
        $this->expectException(InvalidTableDefinitionException::class);
        $this->expectExceptionMessage('must include tenant_id');

        $harness = Harness::sqlite(false);
        $harness->schema->create('probe_bad_uq', TableKind::TENANT, function (Blueprint $table): void {
            $table->ulidPrimary();
            $table->string('extension_number');
            $table->unique(['extension_number']);
        });
    }

    public function testProbeTablesAreCreated(): void
    {
        $harness = Harness::sqlite(false);
        ProbeTables::install($harness->schema);
        self::assertTrue($harness->schema->hasTable('probe_items'));
        self::assertTrue($harness->schema->hasTable('probe_flags'));
    }
}
