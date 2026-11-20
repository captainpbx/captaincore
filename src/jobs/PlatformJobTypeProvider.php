<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

/** Built-in platform job types (tier A). */
final class PlatformJobTypeProvider implements JobTypeProvider
{
    public function jobTypes(): array
    {
        return [
            new JobType(
                id: 'events-ingest',
                module: 'captaincore',
                description: 'Catch-up CEL ingest (captain-events.service is the primary loop)',
                defaultSchedule: 'every:1m',
                timeoutSeconds: 300,
                platformOnly: true,
                autoSchedule: false,
            ),
            new JobType(
                id: 'db-purge',
                module: 'captaincore',
                description: 'Purge expired CDR/CEL/audit rows',
                defaultSchedule: '0 3 * * *',
                timeoutSeconds: 600,
                platformOnly: true,
            ),
            new JobType(
                id: 'geoip-ensure',
                module: 'captaincore',
                description: 'Install DB-IP Lite MMDBs when missing (EndpointWatch location)',
                defaultSchedule: 'every:1h',
                timeoutSeconds: 600,
                platformOnly: true,
            ),
            new JobType(
                id: 'module-channel-check',
                module: 'system',
                description: 'Refresh the module channel index (no download, no apply)',
                defaultSchedule: 'every:24h',
                timeoutSeconds: 120,
                platformOnly: true,
            ),
        ];
    }
}
