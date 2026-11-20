<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

/**
 * Platform defaults for tenant SIP identity and operator-set quotas.
 * Super admin may override per tenant; 0 on a cap means “use this default”.
 *
 * SIP base is never a baked product FQDN. Resolve order: CAPTAIN_SIP_BASE env,
 * then appliance hostname from system desired network.json, else empty (caller
 * must require an explicit sip_domain).
 */
final class TenantSip
{
    public const DEFAULT_MAX_USERS = 20;

    public const DEFAULT_MAX_EXTENSIONS = 20;

    public const DEFAULT_MAX_SUPERVISORS = 5;

    public const DEFAULT_MAX_DEVICES = 20;

    public const DEFAULT_MAX_CONCURRENT_CALLS = 4;

    /** Tenant voicemail storage ceiling in megabytes (operator license). */
    public const DEFAULT_VOICEMAIL_MAX_MB = 500;

    /**
     * @deprecated Use sipBase(). Empty - product must not bake sip.example.com.
     */
    public const BASE = '';

    /**
     * Platform SIP base used for `{slug}.{sip_base}` defaults.
     * Empty when unset - do not invent sip.example.com.
     */
    public static function sipBase(): string
    {
        $env = strtolower(trim((string) (getenv('CAPTAIN_SIP_BASE') ?: ($_ENV['CAPTAIN_SIP_BASE'] ?? ''))));
        if (self::usableHost($env, allowLabPlaceholder: true)) {
            return $env;
        }
        $host = self::applianceHostname();
        if (self::usableHost($host, allowLabPlaceholder: false)) {
            return $host;
        }

        return '';
    }

    public static function defaultDomain(string $slug): string
    {
        $base = self::sipBase();
        if ($base === '') {
            throw new \RuntimeException('SIP base is not configured; set tenant sip_domain explicitly or CAPTAIN_SIP_BASE / appliance hostname.');
        }

        return $slug . '.' . $base;
    }

    public static function usableHost(string $host, bool $allowLabPlaceholder = false): bool
    {
        $host = strtolower(trim($host));
        if ($host === '' || str_contains($host, '/') || str_contains($host, ' ')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }
        if (!$allowLabPlaceholder && in_array($host, ['localhost', 'sip.example.com', 'example.com'], true)) {
            return false;
        }
        if ($host === 'localhost') {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host);
    }

    private static function applianceHostname(): string
    {
        $root = getenv('CAPTAIN_DATADIR');
        if (!is_string($root) || $root === '') {
            $root = '/var/lib/captainpbx';
        }
        $candidates = [
            rtrim($root, '/') . '/system/desired/network.json',
        ];
        foreach ($candidates as $file) {
            if (!is_readable($file)) {
                continue;
            }
            $raw = @file_get_contents($file);
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            try {
                $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                continue;
            }
            if (!is_array($decoded)) {
                continue;
            }
            $hint = strtolower(trim((string) ($decoded['hostname'] ?? '')));
            if ($hint !== '') {
                return $hint;
            }
        }

        return '';
    }
}
