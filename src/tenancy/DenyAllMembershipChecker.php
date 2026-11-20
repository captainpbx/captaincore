<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

/**
 * Fail-closed membership until the Users module registers UserTenant.
 */
final class DenyAllMembershipChecker implements TenantMembershipChecker
{
    public function belongs(string $accountId, string $tenantId): bool
    {
        return false;
    }
}
