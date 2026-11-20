<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database;

enum TableKind: string
{
    case SYSTEM = 'SYSTEM';
    case GLOBAL = 'GLOBAL';
    case TENANT = 'TENANT';

    public function requiresTenantId(): bool
    {
        return $this === self::TENANT;
    }
}
