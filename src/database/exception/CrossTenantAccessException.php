<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Exception;

final class CrossTenantAccessException extends DatabaseException
{
    public static function write(string $table): self
    {
        return new self('Refusing cross-tenant write on "' . $table . '"');
    }

    public static function query(string $table): self
    {
        return new self('Refusing tenant-naive query on "' . $table . '"');
    }
}
