<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Own-extension helpers for the user portal. Implemented by Users - never import that module.
 */
interface UserExtensionScope
{
    /**
     * @return list<string>
     */
    public function linkedExtensionIds(string $userId): array;

    public function assertOwnsExtension(string $userId, string $extensionId): void;

    /**
     * Map a tenant + desk number to the owner’s web login (no TenantContext required).
     *
     * @return array{login: string, user_id: string, extension_id: string}|null
     */
    public function resolveOwnerLogin(string $tenantId, string $extensionNumber): ?array;

    /**
     * @return list<string>
     */
    public function ownNumbers(string $userId): array;

    public function membershipCount(string $userId): int;
}
