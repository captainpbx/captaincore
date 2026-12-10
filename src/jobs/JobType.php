<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

/**
 * Module-registered job type (catalog). Tenant schedule instances reference these ids.
 */
final class JobType
{
    /**
     * @param array<string, mixed> $payloadSchema
     */
    public function __construct(
        public readonly string $id,
        public readonly string $module,
        public readonly string $description,
        public readonly string $defaultSchedule,
        public readonly int $timeoutSeconds = 120,
        public readonly array $payloadSchema = [],
        public readonly bool $platformOnly = false,
        public readonly bool $skipIfRunning = true,
        public readonly bool $autoSchedule = true,
        public readonly bool $manualOnly = false,
    ) {
    }
}
