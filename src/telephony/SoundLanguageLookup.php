<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/** Implemented by the sounds module. */
interface SoundLanguageLookup
{
    public function tenantDefaultLanguage(TenantContext $context): string;

    /**
     * @return list<array{code: string, installed: bool}>
     */
    public function installedLanguages(): array;
}
