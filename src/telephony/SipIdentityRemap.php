<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Devices rewrite SIP object names after a tenant sip_domain change.
 * Tenants call this port - they must not import the devices module.
 */
interface SipIdentityRemap
{
    /**
     * Replace every device endpoint_id for the tenant, retire the previous
     * PJSIP/MWI objects in Asterisk, and mark Sync & Apply pending so the
     * new identities are generated.
     */
    public function remapTenantSipDomain(string $tenantId, string $oldSipDomain, string $newSipDomain): void;
}
