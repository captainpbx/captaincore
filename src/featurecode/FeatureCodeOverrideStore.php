<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\FeatureCode;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

interface FeatureCodeOverrideStore
{
    /**
     * @return array<string, array{pattern: ?string, enabled: ?bool}> keyed by feature_id
     */
    public function forTenant(TenantContext $context): array;
}
