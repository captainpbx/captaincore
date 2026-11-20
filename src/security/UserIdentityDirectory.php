<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * User ↔ Identity. Auth must not import the Users module.
 */
interface UserIdentityDirectory
{
    public function userIdForIdentity(string $identityId): ?string;

    public function identityIdForUser(string $userId): ?string;

    public function provisionUser(string $identityId, string $displayName, bool $platformAdmin): string;

    public function isPlatformAdmin(string $userId): bool;

    /** Remove the Users-module profile and platform-role rows for this identity. */
    public function purgeForIdentity(string $identityId): void;
}
