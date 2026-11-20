<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Tenant;

use CaptainPbx\CaptainCore\Database\Ulid;
use InvalidArgumentException;

/**
 * Explicit tenant (or SYSTEM) scope for a unit of work. Not a global mutable singleton.
 */
final readonly class TenantContext
{
    private function __construct(
        private bool $system,
        private ?string $tenantId,
    ) {
    }

    public static function system(): self
    {
        return new self(true, null);
    }

    public static function forTenant(string $tenantId): self
    {
        Ulid::assertValid($tenantId);

        return new self(false, $tenantId);
    }

    public function isSystem(): bool
    {
        return $this->system;
    }

    public function isTenant(): bool
    {
        return !$this->system;
    }

    public function tenantId(): string
    {
        if ($this->tenantId === null) {
            throw new InvalidArgumentException('SYSTEM context has no tenant id');
        }

        return $this->tenantId;
    }

    public function tenantIdOrNull(): ?string
    {
        return $this->tenantId;
    }
}
