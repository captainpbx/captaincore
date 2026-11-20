<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Destination;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

interface DestinationCategoryProvider
{
    public function type(): string;
    public function label(): string;
    public function order(): int;
    public function requiresTarget(): bool;

    /** @return list<array{id: string, label: string, meta?: array<string, mixed>}> */
    public function listTargets(TenantContext $context): array;

    public function exists(TenantContext $context, ?string $id, ?string $arg = null): bool;

    /** @return list<string> */
    public function compile(TenantContext $context, ?string $id, ?string $arg = null): array;

    public function labelFor(TenantContext $context, ?string $id, ?string $arg = null): string;
}
