<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

final class NullTenantLookup implements TenantLookup
{
    public function exists(string $tenantId): bool
    {
        return false;
    }

    public function slug(string $tenantId): ?string
    {
        return null;
    }

    public function name(string $tenantId): ?string
    {
        return null;
    }

    public function sipDomain(string $tenantId): ?string
    {
        return null;
    }

    public function idBySlugOrDomain(string $host): ?string
    {
        return null;
    }

    public function license(string $tenantId): array
    {
        return [
            'max_users' => TenantSip::DEFAULT_MAX_USERS,
            'max_extensions' => TenantSip::DEFAULT_MAX_EXTENSIONS,
            'max_supervisors' => TenantSip::DEFAULT_MAX_SUPERVISORS,
            'max_devices' => TenantSip::DEFAULT_MAX_DEVICES,
            'max_concurrent_calls' => TenantSip::DEFAULT_MAX_CONCURRENT_CALLS,
            'max_outbound_calls' => 0,
            'voicemail_max_mb' => TenantSip::DEFAULT_VOICEMAIL_MAX_MB,
        ];
    }

    public function activeTenants(): array
    {
        return [];
    }
}
