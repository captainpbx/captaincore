<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\FeatureCode;

use CaptainPbx\CaptainCore\Database\Validation\ValidationException;

/** Cold-dial feature patterns: star + digits / * / # only (v1). */
final class FeatureCodePattern
{
    public static function isValid(string $pattern): bool
    {
        return (bool) preg_match('/^\*[0-9*#]+$/', $pattern);
    }

    public static function assertValid(string $pattern): void
    {
        if (!self::isValid($pattern)) {
            throw new ValidationException(['pattern' => ['invalid']]);
        }
    }
}
