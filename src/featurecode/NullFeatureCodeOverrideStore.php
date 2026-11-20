<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\FeatureCode;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

final class NullFeatureCodeOverrideStore implements FeatureCodeOverrideStore
{
    public function forTenant(TenantContext $context): array
    {
        return [];
    }
}
