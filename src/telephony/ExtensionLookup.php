<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Devices talk to extensions through this port. No sibling-module imports.
 */
interface ExtensionLookup
{
    /**
     * Extension in the current TenantContext, or null (missing or other tenant).
     *
     * @return array{id: string, number: string, display_name: string}|null
     */
    public function findInCurrentTenant(string $extensionId): ?array;

    /**
     * Extension id for a number inside a tenant (no current TenantContext required).
     */
    public function idByNumber(string $tenantId, string $number): ?string;

    /**
     * All tenants’ extensions for dialplan/PJSIP compilers (SYSTEM).
     *
     * @return list<array{
     *     id: string,
     *     tenant_id: string,
     *     tenant_slug: string,
     *     number: string,
     *     display_name: string,
     *     ring_timeout: int,
     *     outbound_cid: string,
     *     call_group: string,
     *     pickup_group: string
     * }>
     */
    public function compileHints(): array;

    /**
     * Enabled extension numbers grouped by team id (empty team omitted).
     *
     * @return array<string, list<string>>
     */
    public function numbersByTeam(string $tenantId): array;

    /**
     * All enabled extension numbers in the tenant.
     *
     * @return list<string>
     */
    public function numbers(string $tenantId): array;

    /**
     * Update display name only - does not sync the linked user (avoids a loop).
     */
    public function syncDisplayName(string $extensionId, string $displayName): void;

    /**
     * Remove extension row and devices only. Caller must authorize; does not cascade to users.
     */
    public function deleteInCurrentTenant(string $extensionId): void;
}
