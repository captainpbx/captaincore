<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

interface ImportMediaTarget
{
    public function kind(): string;

    /**
     * @param array<string, mixed> $meta
     */
    public function store(TenantContext $tenant, array $meta, string $sourcePath, ImportRefs $refs): ImportOutcome;

    public function remove(TenantContext $tenant, string $id): void;
}
