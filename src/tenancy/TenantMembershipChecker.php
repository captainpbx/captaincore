<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

/**
 * May this identity administer or use this customer tenant?
 */
interface TenantMembershipChecker
{
    public function belongs(string $accountId, string $tenantId): bool;
}
