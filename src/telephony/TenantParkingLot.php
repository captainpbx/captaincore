<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/** Implemented by the parking module. */
interface TenantParkingLot
{
    /**
     * Asterisk res_parking section name for this tenant’s default lot, or null.
     */
    public function defaultLotName(string $tenantSlug): ?string;
}
