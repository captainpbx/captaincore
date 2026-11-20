<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use RuntimeException;

final class CsrfRejectedException extends RuntimeException
{
    public static function missing(): self
    {
        return new self('CSRF token missing or invalid');
    }
}
