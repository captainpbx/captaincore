<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/**
 * A module that answers its own dialable numbers (outside extensions, page groups, ring groups …)
 * reports them here, so the other number checks refuse to hand the same number out again.
 */
interface DialNumberReservation
{
    /** Human label of what uses this number in the tenant (e.g. "Emergency code Code Blue"), or null. */
    public function ownerOf(TenantContext $context, string $number): ?string;
}
