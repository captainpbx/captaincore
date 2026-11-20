<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Queue;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/**
 * Report read models. Queue Reports never scans CDR as the primary source.
 * Port only - implementer is Queue Management (`queues` module).
 */
interface QueueFacts
{
    /**
     * @return list<array<string, mixed>>
     */
    public function callFacts(TenantContext $context, int $limit = 200): array;

    /**
     * @return array{offered: int, answered: int, abandoned: int, overflow: int}
     */
    public function summary(TenantContext $context): array;

    /**
     * Pause sessions: count, duration (open sessions count through now), and totals by reason.
     *
     * @param array{from?: string, to?: string} $query
     * @return array{
     *   pauses: int,
     *   paused_seconds: int,
     *   open: int,
     *   by_reason: list<array{code: string, label: string, pauses: int, seconds: int}>
     * }
     */
    public function pauseSummary(TenantContext $context, array $query = []): array;

    /**
     * Call visits for a report window. Never a live board snapshot.
     *
     * @param array{from?: string, to?: string, queue_id?: string, limit?: int} $query
     * @return list<array<string, mixed>>
     */
    public function callFactsFiltered(TenantContext $context, array $query): array;

    /**
     * @return list<array{id: string, name: string, number: string}>
     */
    public function reportQueues(TenantContext $context): array;

    /**
     * Extension labels used to join pause sessions (extension_id) to call/ring interfaces.
     *
     * @return list<array{id: string, number: string, name: string}>
     */
    public function agentDirectory(TenantContext $context): array;

    /**
     * Per-agent ring attempts (answered / miss / dump).
     *
     * @param array{from?: string, to?: string, queue_id?: string, limit?: int} $query
     * @return list<array<string, mixed>>
     */
    public function attemptFactsFiltered(TenantContext $context, array $query): array;

    /**
     * Pause sessions overlapping the window. Duration is clipped to from/to.
     *
     * @param array{from?: string, to?: string, queue_id?: string, limit?: int} $query
     * @return list<array<string, mixed>>
     */
    public function pauseSessionsFiltered(TenantContext $context, array $query): array;

    /**
     * Login, logout, pause, and unpause events.
     *
     * @param array{from?: string, to?: string, queue_id?: string, limit?: int} $query
     * @return list<array<string, mixed>>
     */
    public function memberFactsFiltered(TenantContext $context, array $query): array;
}
