<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Read login accounts without importing the Auth module. Users implements directory UI on top of this.
 */
interface AccountDirectory
{
    /**
     * @return array<string, mixed>|null
     */
    public function find(string $accountId): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findByLogin(string $login): ?array;
}
