<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

final class EmptyMohClassLookup implements MohClassLookup
{
    public function asteriskClassName(TenantContext $context, string $classId): ?string
    {
        return null;
    }

    public function listClasses(TenantContext $context): array
    {
        return [];
    }
}
