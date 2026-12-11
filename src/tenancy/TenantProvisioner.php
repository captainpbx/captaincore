<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

/**
 * Opens the organization for a full-system import. The caller is Captain Import.
 */
interface TenantProvisioner
{
    /**
     * The organization with this name (case and extra spaces ignored), if there is one.
     *
     * @return array{id: string, name: string, slug: string}|null
     */
    public function findByName(string $name): ?array;

    /**
     * Reuses the organization with this name, or creates it. Running an import again never makes a second copy.
     *
     * @return array{id: string, name: string, slug: string, reused: bool}
     */
    public function provision(string $name): array;
}
