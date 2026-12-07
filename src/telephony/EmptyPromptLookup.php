<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

final class EmptyPromptLookup implements PromptLookup
{
    public function playbackPath(TenantContext $context, string $promptId): ?string
    {
        return null;
    }

    public function listReady(TenantContext $context): array
    {
        return [];
    }

    public function exists(TenantContext $context, string $promptId): bool
    {
        return false;
    }

    public function durationMs(TenantContext $context, string $promptId): ?int
    {
        return null;
    }
}
