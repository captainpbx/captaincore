<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database;

use InvalidArgumentException;

/**
 * Crockford Base32 ULID stored as CHAR(26). Public identifiers are never auto-increment integers.
 */
final class Ulid
{
    public const LENGTH = 26;
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function generate(): string
    {
        $ms = (int) floor(microtime(true) * 1000);
        $time = '';
        for ($i = 0; $i < 10; $i++) {
            $time = self::ALPHABET[$ms % 32] . $time;
            $ms = intdiv($ms, 32);
        }

        $bytes = random_bytes(10);
        $bits = '';
        for ($i = 0; $i < 10; $i++) {
            $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
        }

        $rand = '';
        for ($i = 0; $i < 16; $i++) {
            $rand .= self::ALPHABET[bindec(substr($bits, $i * 5, 5))];
        }

        return $time . $rand;
    }

    private static string $last = '';

    /**
     * Like generate(), but strictly increasing within this process even when several ids are made in
     * the same millisecond (for ids that double as an ordering cursor).
     */
    public static function monotonic(): string
    {
        $id = self::generate();
        if (self::$last !== '' && strcmp($id, self::$last) <= 0) {
            $id = self::increment(self::$last);
        }

        return self::$last = $id;
    }

    private static function increment(string $id): string
    {
        $chars = str_split($id);
        for ($i = self::LENGTH - 1; $i >= 10; $i--) {
            $pos = strpos(self::ALPHABET, $chars[$i]);
            if ($pos < 31) {
                $chars[$i] = self::ALPHABET[$pos + 1];

                return implode('', $chars);
            }
            $chars[$i] = '0';
        }

        // Random part exhausted within one millisecond: practically impossible; fall back to a new id.
        return self::generate();
    }

    public static function assertValid(string $id): void
    {
        if (!self::isValid($id)) {
            throw new InvalidArgumentException('Invalid ULID');
        }
    }

    public static function isValid(string $id): bool
    {
        return (bool) preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/', strtoupper($id));
    }
}
