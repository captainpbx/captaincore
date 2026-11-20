<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

interface TrunkDirectory
{
    /**
     * @return list<array{id: string, name: string, endpoint: string, registration: string, sends_register: bool, direction: string, enabled: bool, outbound_cid: string, max_channels: int}>
     */
    public function listForTenant(TenantContext $context): array;

    public function endpointName(string $trunkId, TenantContext $context): string;

    public function assertUsable(string $trunkId, TenantContext $context): void;
}
