<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Re-bind session permissions after tenant / view switch without rotating the session id.
 */
interface IdentityRefresher
{
    public function refreshIdentity(?string $tenantId): void;
}
