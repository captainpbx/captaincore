<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/**
 * Resolve tenant prompt library entries to Asterisk Playback paths.
 * Implemented by the prompts module.
 */
interface PromptLookup
{
    /**
     * Absolute path without file extension for Playback()/Background(), or null if missing/not ready.
     */
    public function playbackPath(TenantContext $context, string $promptId): ?string;

    /**
     * @return list<array{id: string, name: string, status: string}>
     */
    public function listReady(TenantContext $context): array;

    public function exists(TenantContext $context, string $promptId): bool;

    /** Duration in milliseconds when known, otherwise null. */
    public function durationMs(TenantContext $context, string $promptId): ?int;
}
