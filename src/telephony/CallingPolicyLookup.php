<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Calling Policy resolve + compile maps. Implemented by the callingpolicy module.
 * Null = unrestricted (no policy assigned / module absent in tests).
 */
interface CallingPolicyLookup
{
    /**
     * Effective outside-calling policy id for an extension number, or null if unrestricted.
     */
    public function effectiveOutsidePolicyId(string $tenantId, string $extensionNumber): ?string;

    /**
     * Effective internal-calling policy id for an extension number, or null if unrestricted.
     */
    public function effectiveInternalPolicyId(string $tenantId, string $extensionNumber): ?string;

    /**
     * @return list<array{
     *     tenant_id: string,
     *     tenant_slug: string,
     *     number: string,
     *     outside_policy_id: string,
     *     internal_policy_id: string
     * }>
     */
    public function extensionPolicyMap(): array;

    /**
     * Full compile payload for dialplan (all tenants).
     *
     * @return list<array<string, mixed>>
     */
    public function compileSets(): array;
}
