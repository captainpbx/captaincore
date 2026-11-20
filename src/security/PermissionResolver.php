<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

interface PermissionResolver
{
    /**
     * @return list<string>
     */
    public function resolve(string $accountId, bool $isPlatformAdmin, ?string $tenantId): array;
}
