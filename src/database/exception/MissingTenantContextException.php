<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Exception;

final class MissingTenantContextException extends DatabaseException
{
    public static function forTable(string $table): self
    {
        return new self(
            'TENANT table "' . $table . '" requires an explicit TenantContext; missing context fails closed'
        );
    }
}
