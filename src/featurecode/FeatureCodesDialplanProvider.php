<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\FeatureCode;

use CaptainPbx\CaptainCore\Asterisk\EndpointName;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Dialplan\DialplanFragment;
use CaptainPbx\CaptainCore\Dialplan\DialplanProvider;
use CaptainPbx\CaptainCore\Tenancy\TenantLookup;

/** Sole writer of [tenant-{slug}-features]. */
final class FeatureCodesDialplanProvider implements DialplanProvider
{
    public function __construct(
        private readonly FeatureCodeRegistry $registry,
        private readonly TenantLookup $tenants,
    ) {
    }

    public function fragments(): array
    {
        $fragments = [];
        foreach ($this->tenants->activeTenants() as $tenant) {
            $slug = (string) $tenant['slug'];
            $ctx = TenantContext::forTenant((string) $tenant['id']);
            $name = EndpointName::features($slug);
            $fragments[] = new DialplanFragment(
                $name,
                $this->registry->compileFeaturesContext($ctx, $name),
                'framework',
            );
        }

        return $fragments;
    }
}
