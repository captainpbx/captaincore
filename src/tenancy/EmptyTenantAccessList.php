<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

final class EmptyTenantAccessList implements TenantAccessList
{
    public function tenantIdsFor(string $accountId): array
    {
        return [];
    }
}
