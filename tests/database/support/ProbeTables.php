<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database\Support;

use CaptainPbx\CaptainCore\Database\Schema\Blueprint;
use CaptainPbx\CaptainCore\Database\Schema\Schema;
use CaptainPbx\CaptainCore\Database\TableKind;

final class ProbeTables
{
    public static function install(Schema $schema): void
    {
        $schema->create('probe_items', TableKind::TENANT, function (Blueprint $table): void {
            $table->ulidPrimary();
            $table->ulid('tenant_id');
            $table->string('name');
            $table->string('secret');
            $table->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'name']);
        });

        $schema->create('probe_flags', TableKind::SYSTEM, function (Blueprint $table): void {
            $table->ulidPrimary();
            $table->string('key', 64);
            $table->string('value');
            $table->unique(['key']);
        });
    }
}
