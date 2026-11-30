<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Create / disable login accounts. Implemented by Auth - Users must not import Auth types.
 */
interface AccountProvisioner
{
    public function createAccount(
        string $username,
        ?string $email,
        string $password,
        ?string $tenantId = null,
        bool $enforceMinLength = true,
    ): string;

    /**
     * Patch login identity fields. Keys: username (string), email (string|null).
     *
     * @param array{username?: string, email?: string|null} $fields
     */
    public function updateLogin(string $accountId, array $fields): void;

    /**
     * Create a platform administrator account and return its id.
     */
    public function createPlatformAdmin(string $username, ?string $email, string $password, bool $readonly = false): string;

    public function setPassword(string $accountId, string $password): void;

    public function setAccountStatus(string $accountId, string $status): void;

    public function deleteAccount(string $accountId): void;

    public function releaseTenantLogin(string $accountId, string $tenantId): void;
}
