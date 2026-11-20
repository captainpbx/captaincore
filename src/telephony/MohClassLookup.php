<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/** Implemented by the moh module. */
interface MohClassLookup
{
    /** Asterisk MOH class name (globally unique), or null. */
    public function asteriskClassName(TenantContext $context, string $classId): ?string;

    /**
     * @return list<array{id: string, name: string, asterisk_class: string}>
     */
    public function listClasses(TenantContext $context): array;
}
