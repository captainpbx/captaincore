<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Prefer catalog unit names (captain-*). If that unit file is missing, map to
 * {prefix}-{suffix} when CAPTAIN_SYSTEMD_LEGACY_PREFIX is set (development
 * appliances that still ship older unit filenames).
 */
final class SystemdUnitResolver
{
    /** @var array<string, string> */
    private array $cache = [];

    private readonly string $legacyPrefix;

    public function __construct(
        ?string $legacyPrefix = null,
        private readonly ?\Closure $existsCheck = null,
    ) {
        if ($legacyPrefix === null) {
            $fromEnv = $_ENV['CAPTAIN_SYSTEMD_LEGACY_PREFIX']
                ?? $_SERVER['CAPTAIN_SYSTEMD_LEGACY_PREFIX']
                ?? getenv('CAPTAIN_SYSTEMD_LEGACY_PREFIX');
            $legacyPrefix = is_string($fromEnv) ? $fromEnv : '';
        }
        $this->legacyPrefix = rtrim(trim($legacyPrefix), '-');
    }

    public function resolve(string $unit): string
    {
        if (isset($this->cache[$unit])) {
            return $this->cache[$unit];
        }
        if ($this->unitFileExists($unit)) {
            return $this->cache[$unit] = $unit;
        }
        if (str_starts_with($unit, 'captain-') && $this->legacyPrefix !== '') {
            $legacy = $this->legacyPrefix . '-' . substr($unit, strlen('captain-'));
            if ($this->unitFileExists($legacy)) {
                return $this->cache[$unit] = $legacy;
            }
        }

        return $this->cache[$unit] = $unit;
    }

    /**
     * @param list<string> $units
     * @return list<string>
     */
    public function resolveMany(array $units): array
    {
        $out = [];
        foreach ($units as $unit) {
            $resolved = $this->resolve($unit);
            if (!in_array($resolved, $out, true)) {
                $out[] = $resolved;
            }
        }

        return $out;
    }

    private function unitFileExists(string $unit): bool
    {
        if ($this->existsCheck instanceof \Closure) {
            return (bool) ($this->existsCheck)($unit);
        }
        $name = str_contains($unit, '.') ? $unit : $unit . '.service';
        foreach (['/etc/systemd/system/', '/lib/systemd/system/', '/usr/lib/systemd/system/'] as $dir) {
            if (is_file($dir . $name)) {
                return true;
            }
        }

        return false;
    }
}
