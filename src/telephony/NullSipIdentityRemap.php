<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

final class NullSipIdentityRemap implements SipIdentityRemap
{
    public function remapTenantSipDomain(string $tenantId, string $oldSipDomain, string $newSipDomain): void
    {
    }
}
