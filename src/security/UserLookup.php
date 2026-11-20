<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Groups and other modules resolve users in the current tenant without importing Users.
 */
interface UserLookup
{
    /**
     * @return array{id: string, display_name: string}|null
     */
    public function findInCurrentTenant(string $userId): ?array;
}
