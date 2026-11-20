<?php

declare(strict_types=1);

use CaptainPbx\CaptainCore\Database\Migration\Migration;
use CaptainPbx\CaptainCore\Database\Schema\Blueprint;
use CaptainPbx\CaptainCore\Database\Schema\Schema;
use CaptainPbx\CaptainCore\Database\TableKind;

return new class implements Migration {
    public function module(): string
    {
        return 'probe';
    }

    public function version(): string
    {
        return '001';
    }

    public function description(): string
    {
        return 'create_probe_items';
    }

    public function up(Schema $schema): void
    {
        $schema->create('probe_items', TableKind::TENANT, function (Blueprint $table): void {
            $table->ulidPrimary();
            $table->ulid('tenant_id');
            $table->string('name');
            $table->unique(['tenant_id', 'name']);
        });
    }
};
