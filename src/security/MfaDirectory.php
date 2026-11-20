<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Captain Auth policy and enrollment lookup. Auth module implements; Users reads the port.
 */
interface MfaDirectory
{
    /**
     * @return array{mode: string, surfaces: string, users: int, enrolled: int, missing: int}
     */
    public function tenantSummary(string $tenantId): array;

    /**
     * @param list<string> $identityIds
     * @return array<string, bool>
     */
    public function enrolledForIdentities(array $identityIds): array;
}
