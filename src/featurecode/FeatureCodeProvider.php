<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\FeatureCode;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/**
 * Modules register feature-code defaults and compile dialplan bodies for the effective pattern.
 * Never open [tenant-*-features] - Core FeatureCodesDialplanProvider is the sole writer.
 */
interface FeatureCodeProvider
{
    /** @return list<FeatureCodeDecl> */
    public function declarations(): array;

    /**
     * Dialplan application lines (no exten/priority prefix).
     *
     * @return list<string>
     */
    public function compile(TenantContext $context, string $featureId, string $effectivePattern): array;
}
