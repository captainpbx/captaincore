<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

final class EmptyTenantParkingLot implements TenantParkingLot
{
    public function defaultLotName(string $tenantSlug): ?string
    {
        return null;
    }
}
