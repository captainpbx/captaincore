<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Destination;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Destination\DestinationCategoryProvider;
use CaptainPbx\CaptainCore\Destination\DestinationRegistry;
use PHPUnit\Framework\TestCase;

final class DestinationRegistryCatalogTest extends TestCase
{
    public function testCatalogSkipsProvidersThatThrowWhileListingTargets(): void
    {
        $ok = new class implements DestinationCategoryProvider {
            public function type(): string { return 'hangup'; }
            public function label(): string { return 'Hangup'; }
            public function order(): int { return 1; }
            public function requiresTarget(): bool { return false; }
            public function listTargets(TenantContext $context): array { return []; }
            public function exists(TenantContext $context, ?string $id, ?string $arg = null): bool { return true; }
            public function compile(TenantContext $context, ?string $id, ?string $arg = null): array { return ['Hangup()']; }
            public function labelFor(TenantContext $context, ?string $id, ?string $arg = null): string { return 'Hangup'; }
        };
        $broken = new class implements DestinationCategoryProvider {
            public function type(): string { return 'broken'; }
            public function label(): string { return 'Broken'; }
            public function order(): int { return 2; }
            public function requiresTarget(): bool { return true; }
            public function listTargets(TenantContext $context): array
            {
                throw new \RuntimeException('table missing');
            }
            public function exists(TenantContext $context, ?string $id, ?string $arg = null): bool { return false; }
            public function compile(TenantContext $context, ?string $id, ?string $arg = null): array { return []; }
            public function labelFor(TenantContext $context, ?string $id, ?string $arg = null): string { return 'Broken'; }
        };

        $registry = new DestinationRegistry([$broken, $ok]);
        $catalog = $registry->catalog(TenantContext::forTenant('01ARZ3NDEKTSV4RRFFQ69G5FAV'));

        self::assertCount(1, $catalog);
        self::assertSame('hangup', $catalog[0]['type']);
    }
}
