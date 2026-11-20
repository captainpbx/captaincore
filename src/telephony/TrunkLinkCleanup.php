<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/**
 * Drop cross-module rows that reference a trunk so the trunk row can be deleted.
 * Outbound route membership implements this; phones stay out of it.
 */
interface TrunkLinkCleanup
{
    public function detachTrunk(TenantContext $context, string $trunkId): void;
}
