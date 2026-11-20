<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/** Fallback when Users is not loaded. Treats identity id as user id. */
final class PassthroughUserIdentityDirectory implements UserIdentityDirectory
{
    public function userIdForIdentity(string $identityId): ?string
    {
        return $identityId;
    }

    public function identityIdForUser(string $userId): ?string
    {
        return $userId;
    }

    public function provisionUser(string $identityId, string $displayName, bool $platformAdmin): string
    {
        return $identityId;
    }

    public function isPlatformAdmin(string $userId): bool
    {
        return false;
    }

    public function purgeForIdentity(string $identityId): void
    {
    }
}
