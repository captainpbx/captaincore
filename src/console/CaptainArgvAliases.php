<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Console;

/**
 * Short group names for friendly CLI forms.
 *
 * Example: captain shield status → captain:captainshield:status
 */
final class CaptainArgvAliases
{
    private const GROUPS = [
        'shield' => 'captainshield',
    ];

    public static function group(string $token): string
    {
        $key = strtolower($token);

        return self::GROUPS[$key] ?? $token;
    }

    public static function token(string $token): string
    {
        if (!str_contains($token, ':')) {
            return self::group($token);
        }

        $parts = explode(':', $token);
        if ($parts === []) {
            return $token;
        }
        if (strtolower($parts[0]) === 'captain' && isset($parts[1])) {
            $parts[1] = self::group($parts[1]);

            return implode(':', $parts);
        }
        $parts[0] = self::group($parts[0]);

        return implode(':', $parts);
    }
}
