<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Exception;

final class UnconfiguredConnectionException extends DatabaseException
{
    public static function missingDsn(): self
    {
        return new self('DATABASE_URL is not configured');
    }
}
