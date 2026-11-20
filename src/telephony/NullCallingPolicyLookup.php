<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

final class NullCallingPolicyLookup implements CallingPolicyLookup
{
    public function effectiveOutsidePolicyId(string $tenantId, string $extensionNumber): ?string
    {
        return null;
    }

    public function effectiveInternalPolicyId(string $tenantId, string $extensionNumber): ?string
    {
        return null;
    }

    public function extensionPolicyMap(): array
    {
        return [];
    }

    public function compileSets(): array
    {
        return [];
    }
}
