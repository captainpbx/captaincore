<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

interface TenantAccessList
{
    /**
     * Tenant ids this account may enter. Empty for identities with no UserTenant rows.
     *
     * @return list<string>
     */
    public function tenantIdsFor(string $accountId): array;
}
