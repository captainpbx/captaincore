<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

final class EmptyUserExtensionScope implements UserExtensionScope
{
    public function linkedExtensionIds(string $userId): array
    {
        return [];
    }

    public function assertOwnsExtension(string $userId, string $extensionId): void
    {
        throw new AccessDeniedException('extensions.self.write');
    }

    public function resolveOwnerLogin(string $tenantId, string $extensionNumber): ?array
    {
        return null;
    }

    public function ownNumbers(string $userId): array
    {
        return [];
    }

    public function membershipCount(string $userId): int
    {
        return 0;
    }
}
