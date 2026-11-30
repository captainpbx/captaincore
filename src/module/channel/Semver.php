<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Channel;

/**
 * Numeric x.y.z compare. Pre-release suffix is lower than the same numbers.
 */
final class Semver
{
    public static function greaterThan(string $left, string $right): bool
    {
        return self::compare($left, $right) > 0;
    }

    public static function compare(string $left, string $right): int
    {
        $a = self::parse($left);
        $b = self::parse($right);
        foreach ([0, 1, 2] as $i) {
            if ($a['core'][$i] !== $b['core'][$i]) {
                return $a['core'][$i] <=> $b['core'][$i];
            }
        }
        if ($a['pre'] === $b['pre']) {
            return 0;
        }
        if ($a['pre'] === '') {
            return 1;
        }
        if ($b['pre'] === '') {
            return -1;
        }

        return $a['pre'] <=> $b['pre'];
    }

    public static function normalize(string $version): string
    {
        $parsed = self::parse($version);
        $out = implode('.', $parsed['core']);
        if ($parsed['pre'] !== '') {
            $out .= '-' . $parsed['pre'];
        }

        return $out;
    }

    /**
     * Drop a pre-release suffix and increment major, minor, or patch.
     */
    public static function bump(string $version, string $part): string
    {
        $part = strtolower(trim($part));
        $parsed = self::parse($version);
        [$major, $minor, $patch] = $parsed['core'];
        if ($part === 'major') {
            return ($major + 1) . '.0.0';
        }
        if ($part === 'minor') {
            return $major . '.' . ($minor + 1) . '.0';
        }
        if ($part === 'patch') {
            return $major . '.' . $minor . '.' . ($patch + 1);
        }

        throw new \InvalidArgumentException('bump must be patch, minor, or major');
    }

    /**
     * @return array{core: array{0: int, 1: int, 2: int}, pre: string}
     */
    private static function parse(string $version): array
    {
        $version = trim($version);
        if (str_starts_with($version, 'v') || str_starts_with($version, 'V')) {
            $version = substr($version, 1);
        }
        if ($version === '' || !preg_match('/^(\d+)(?:\.(\d+))?(?:\.(\d+))?(?:-([A-Za-z0-9.-]+))?$/', $version, $m)) {
            return ['core' => [0, 0, 0], 'pre' => ''];
        }

        return [
            'core' => [(int) $m[1], (int) ($m[2] ?? 0), (int) ($m[3] ?? 0)],
            'pre' => (string) ($m[4] ?? ''),
        ];
    }
}
