<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Net;

/**
 * Bare IPv4/IPv6 from mixed values such as "203.0.113.24:20735" or "[2001:db8::1]:5060".
 */
final class IpHost
{
    public static function normalize(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\[([0-9a-fA-F:]+)\](?::(\d{1,5}))?$/', $value, $m) === 1) {
            $value = $m[1];
        } elseif (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):(\d{1,5})$/', $value, $m) === 1) {
            $value = $m[1];
        }
        if (filter_var($value, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return $value;
    }

    public static function isPublic(string $value): bool
    {
        $ip = self::normalize($value);
        if ($ip === null) {
            return false;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    public static function isPrivateOrReserved(string $value): bool
    {
        $ip = self::normalize($value);
        if ($ip === null) {
            return false;
        }

        return !self::isPublic($ip);
    }
}
