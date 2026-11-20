<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Destination;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

final class BuiltinDestinationCategory implements DestinationCategoryProvider
{
    /** @param 'hangup'|'busy'|'congestion' $type */
    public function __construct(private readonly string $type)
    {
        if (!in_array($type, ['hangup', 'busy', 'congestion'], true)) {
            throw new \InvalidArgumentException('Invalid built-in destination');
        }
    }

    public function type(): string { return $this->type; }
    public function label(): string { return ucfirst($this->type); }
    public function order(): int { return ['hangup' => 900, 'busy' => 910, 'congestion' => 920][$this->type]; }
    public function requiresTarget(): bool { return false; }
    public function listTargets(TenantContext $context): array { return []; }
    public function exists(TenantContext $context, ?string $id, ?string $arg = null): bool { return true; }

    public function compile(TenantContext $context, ?string $id, ?string $arg = null): array
    {
        return match ($this->type) {
            'busy' => ['Busy(20)', 'Hangup()'],
            'congestion' => ['Congestion(20)', 'Hangup()'],
            default => ['Hangup()'],
        };
    }

    public function labelFor(TenantContext $context, ?string $id, ?string $arg = null): string
    {
        return $this->label();
    }
}
