<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security\Identity;

final class UnimplementedIdentityProvider implements IdentityProvider
{
    public function __construct(
        private readonly string $id,
        private readonly string $label,
        private readonly string $kind,
        private readonly bool $tenantScoped = true,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function isImplemented(): bool
    {
        return false;
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function tenantScoped(): bool
    {
        return $this->tenantScoped;
    }

    public function authenticatePassword(string $login, string $password): ?array
    {
        return null;
    }
}
