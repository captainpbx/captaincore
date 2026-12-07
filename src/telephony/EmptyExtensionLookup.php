<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

final class EmptyExtensionLookup implements ExtensionLookup
{
    public function findInCurrentTenant(string $extensionId): ?array
    {
        return null;
    }

    public function idByNumber(string $tenantId, string $number): ?string
    {
        return null;
    }

    public function compileHints(): array
    {
        return [];
    }

    public function numbersByTeam(string $tenantId): array
    {
        return [];
    }

    public function numbers(string $tenantId): array
    {
        return [];
    }

    public function syncDisplayName(string $extensionId, string $displayName): void
    {
    }

    public function deleteInCurrentTenant(string $extensionId): void
    {
    }
}
