<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

final class EmptyLinkedUserDirectory implements LinkedUserDirectory
{
    public function provisionOwner(string $extensionId, string $number, string $displayName, array $opts = []): array
    {
        return [
            'user_id' => '',
            'username' => $number,
            'web_password' => '',
            'role' => 'tenant_user',
        ];
    }

    public function syncDisplayName(string $extensionId, string $displayName): void
    {
    }

    public function setOwnerPassword(string $extensionId, string $password): void
    {
    }

    public function revealOwnerPassword(string $extensionId): ?string
    {
        return null;
    }

    public function rememberUserPassword(string $userId, string $password): void
    {
    }

    public function revealUserPassword(string $userId): ?string
    {
        return null;
    }

    public function ownerForExtension(string $extensionId): ?array
    {
        return null;
    }

    public function unlinkExtension(string $extensionId): void
    {
    }

    public function deleteOwnerForExtension(string $extensionId): void
    {
    }

    public function purgeFromTenant(string $userId): void
    {
    }
}
