<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

use CaptainPbx\CaptainCore\Security\AccessDeniedException;
use CaptainPbx\CaptainCore\Security\Identity;

final class TenantAuthorization
{
    public function __construct(
        private readonly TenantMembershipChecker $memberships,
    ) {
    }

    public function canUseTenant(?Identity $identity, string $tenantId): bool
    {
        if ($identity === null) {
            return false;
        }
        if ($identity->isPlatformAdmin) {
            return true;
        }

        return $this->memberships->belongs($identity->id, $tenantId);
    }

    public function assertCanUseTenant(?Identity $identity, string $tenantId): void
    {
        if (!$this->canUseTenant($identity, $tenantId)) {
            throw new AccessDeniedException('tenants.read');
        }
    }
}
