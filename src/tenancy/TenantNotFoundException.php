<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

use CaptainPbx\CaptainCore\Http\NotFoundException;

final class TenantNotFoundException extends NotFoundException
{
    public static function forId(string $id): self
    {
        return new self('Tenant not found: ' . $id);
    }
}
