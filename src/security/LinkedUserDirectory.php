<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Extensions provision an owner User without importing the Users module.
 */
interface LinkedUserDirectory
{
    /**
     * @param array{
     *     username?: string,
     *     password?: string,
     *     email?: string|null,
     *     role?: string
     * } $opts
     * @return array{user_id: string, username: string, web_password: string, role: string}
     */
    public function provisionOwner(string $extensionId, string $number, string $displayName, array $opts = []): array;

    public function syncDisplayName(string $extensionId, string $displayName): void;

    public function setOwnerPassword(string $extensionId, string $password): void;

    /** Plain login password for the extension owner, or null if none is stored. */
    public function revealOwnerPassword(string $extensionId): ?string;

    /** Keep a recoverable copy when an admin sets a user password from Users. */
    public function rememberUserPassword(string $userId, string $password): void;

    /** Plain login password for a user (owner extension link), or null if none is stored. */
    public function revealUserPassword(string $userId): ?string;

    /**
     * @return array{id: string, username: string, display_name: string, role: string}|null
     */
    public function ownerForExtension(string $extensionId): ?array;

    public function unlinkExtension(string $extensionId): void;

    /** Remove the owner user for this extension (tenant membership and account when last tenant). */
    public function deleteOwnerForExtension(string $extensionId): void;

    /** Drop tenant roles, links, and membership; delete the global profile when no tenants remain. */
    public function purgeFromTenant(string $userId): void;
}
