<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

final class DefaultPermissionResolver implements PermissionResolver
{
    public function __construct(
        private readonly PermissionCatalog $catalog,
    ) {
    }

    public function resolve(string $accountId, bool $isPlatformAdmin, ?string $tenantId): array
    {
        if ($isPlatformAdmin) {
            return $this->catalog->all();
        }

        return ['auth.password.change'];
    }
}
