<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

final class EmptySoundLanguageLookup implements SoundLanguageLookup
{
    public function tenantDefaultLanguage(TenantContext $context): string
    {
        return 'en';
    }

    public function installedLanguages(): array
    {
        return [];
    }
}
