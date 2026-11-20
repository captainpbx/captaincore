<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security\Identity;

/**
 * Web identity. Never SIP registration. Local is implemented in Auth;
 * LDAP and OIDC/SAML live in future Ldap/Sso modules (tenant-scoped settings).
 */
interface IdentityProvider
{
    public const KIND_PASSWORD = 'password';
    public const KIND_DIRECTORY = 'directory';
    public const KIND_FEDERATED = 'federated';

    public function id(): string;

    public function label(): string;

    public function isImplemented(): bool;

    public function kind(): string;

    /** Connection settings belong to a tenant (LDAP/OIDC), not the platform row. */
    public function tenantScoped(): bool;

    /**
     * Verify a web password. Federated providers return null (redirect later).
     *
     * @return array<string, mixed>|null auth_accounts row
     */
    public function authenticatePassword(string $login, string $password): ?array;
}
