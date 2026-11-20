<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

final class EmptyUserLookup implements UserLookup
{
    public function findInCurrentTenant(string $userId): ?array
    {
        return null;
    }
}
