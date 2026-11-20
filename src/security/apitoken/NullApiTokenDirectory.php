<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security\ApiToken;

final class NullApiTokenDirectory implements ApiTokenDirectory
{
    public function findActive(string $tenantId, string $tokenId): ?array
    {
        return null;
    }

    public function touchLastUsed(string $tenantId, string $tokenId): void
    {
    }
}
