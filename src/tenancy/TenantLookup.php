<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

/**
 * Tenant catalog used by the HTTP binder and compilers without depending on the Tenants module types.
 */
interface TenantLookup
{
    public function exists(string $tenantId): bool;

    public function slug(string $tenantId): ?string;

    public function name(string $tenantId): ?string;

    public function sipDomain(string $tenantId): ?string;

    /**
     * Resolve a Host / login RHS (slug or SIP domain) to a tenant id. Null if unknown.
     */
    public function idBySlugOrDomain(string $host): ?string;

    /**
     * Operator-set seats and call caps. Concurrent/users/extensions/devices are always ≥ 1
     * (0 in storage means the platform default). max_outbound_calls 0 means “same as concurrent”.
     *
     * @return array{
     *     max_users: int,
     *     max_extensions: int,
     *     max_supervisors: int,
     *     max_devices: int,
     *     max_concurrent_calls: int,
     *     max_outbound_calls: int,
     *     voicemail_max_mb: int
     * }
     */
    public function license(string $tenantId): array;

    /**
     * Active tenants for PJSIP / dialplan compile.
     *
     * @return list<array{
     *     id: string,
     *     slug: string,
     *     sip_domain: string,
     *     short_code: string,
     *     max_concurrent_calls: int,
     *     max_outbound_calls: int,
     *     accept_unidentified_sip: bool
     * }>
     */
    public function activeTenants(): array;
}
