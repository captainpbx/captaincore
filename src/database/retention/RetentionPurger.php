<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Retention;

use CaptainPbx\CaptainCore\Database\Clock;
use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Events\CelSource;
use DateInterval;

/**
 * Drops expired volume rows in small batches. Called after CEL ingest (on-the-fly)
 * and from `captain:db:purge` (catch-up). Never deletes CEL that has not been ingested.
 */
final class RetentionPurger
{
    public function __construct(
        private readonly RecordsFactory $factory,
        private readonly Clock $clock,
        private readonly CelSource $celSource,
    ) {
    }

    public function policy(): RetentionPolicy
    {
        $row = $this->factory->system(RetentionPolicy::TABLE)->all()[0] ?? null;

        return RetentionPolicy::fromRow($row);
    }

    /**
     * Walk every tenant plus SYSTEM volume tables. CEL source only drops rows
     * at or below the last ingested id.
     *
     * @return array<string, int>
     */
    public function purgeAll(): array
    {
        $ids = [];
        foreach ($this->factory->global('tenants_tenants')->all() as $tenant) {
            $ids[] = (string) $tenant['id'];
        }
        $checkpoint = $this->factory->system('cel_ingest_checkpoint')->where(['source' => 'cel'])[0] ?? null;
        $last = (int) ($checkpoint['last_ingested_id'] ?? 0);

        return $this->afterIngest($ids, $last);
    }

    /**
     * @return array<string, int>
     */
    public function emptyCounts(): array
    {
        return [
            'cdr_events' => 0,
            'cdr_records' => 0,
            'cdr_report_daily' => 0,
            'audit_events' => 0,
            'auth_login_events' => 0,
            'cel_source' => 0,
        ];
    }

    /**
     * @param list<string> $tenantIds
     * @return array<string, int>
     */
    public function afterIngest(array $tenantIds, int $lastIngestedId): array
    {
        $policy = $this->policy();
        if (!$policy->enabled) {
            return $this->emptyCounts();
        }
        $deleted = $this->emptyCounts();
        foreach (array_unique($tenantIds) as $tenantId) {
            if ($tenantId === '') {
                continue;
            }
            $part = $this->trimTenant(TenantContext::forTenant($tenantId), $policy);
            foreach ($part as $table => $n) {
                $deleted[$table] = ($deleted[$table] ?? 0) + $n;
            }
        }
        $sys = $this->trimSystem($policy);
        $deleted['audit_events'] += $sys['audit_events'];
        $deleted['auth_login_events'] += $sys['auth_login_events'];
        $deleted['cel_source'] = $this->celSource->discardIngestedBefore(
            $lastIngestedId,
            $this->cutoff($policy->celSourceDays),
        );

        return $deleted;
    }

    /**
     * @return array<string, int>
     */
    public function trimTenant(TenantContext $ctx, ?RetentionPolicy $policy = null): array
    {
        $policy ??= $this->policy();
        if (!$policy->enabled) {
            return ['cdr_events' => 0, 'cdr_records' => 0, 'cdr_report_daily' => 0];
        }
        $batch = $policy->purgeBatchSize;
        $events = $this->factory->tenant('cdr_events', $ctx);
        $eventIds = $events->idsOlderThan('occurred_at', $this->cutoff($policy->cdrEventsDays), $batch);
        $eventN = $events->purgeIds($eventIds);

        $records = $this->factory->tenant('cdr_records', $ctx);
        $recordIds = $records->idsOlderThan('start_at', $this->cutoff($policy->cdrRecordsDays), $batch);
        if ($recordIds !== []) {
            $this->dropEventsForRecords($ctx, $recordIds);
        }
        $recordN = $records->purgeIds($recordIds);

        $daily = $this->factory->tenant('cdr_report_daily', $ctx);
        $dayCutoff = substr($this->cutoff($policy->cdrReportDailyDays), 0, 10);
        $dayIds = $daily->idsOlderThan('day', $dayCutoff, $batch);

        return [
            'cdr_events' => $eventN,
            'cdr_records' => $recordN,
            'cdr_report_daily' => $daily->purgeIds($dayIds),
        ];
    }

    /**
     * @return array{audit_events: int, auth_login_events: int}
     */
    public function trimSystem(?RetentionPolicy $policy = null): array
    {
        $policy ??= $this->policy();
        if (!$policy->enabled) {
            return ['audit_events' => 0, 'auth_login_events' => 0];
        }
        $batch = $policy->purgeBatchSize;
        $audit = $this->factory->system('audit_events');
        $login = $this->factory->system('auth_login_events');

        return [
            'audit_events' => $audit->purgeIds(
                $audit->idsOlderThan('created_at', $this->cutoff($policy->auditEventsDays), $batch),
            ),
            'auth_login_events' => $login->purgeIds(
                $login->idsOlderThan('created_at', $this->cutoff($policy->loginEventsDays), $batch),
            ),
        ];
    }

    /**
     * @param list<string> $recordIds
     */
    private function dropEventsForRecords(TenantContext $ctx, array $recordIds): void
    {
        $records = $this->factory->tenant('cdr_records', $ctx);
        $events = $this->factory->tenant('cdr_events', $ctx);
        $eventIds = [];
        $aliasIds = [];
        foreach ($recordIds as $id) {
            $row = $records->find($id);
            if ($row === null) {
                continue;
            }
            $linked = (string) ($row['linkedid'] ?? '');
            if ($linked === '') {
                continue;
            }
            foreach ($events->where(['linkedid' => $linked]) as $event) {
                $eventIds[] = (string) $event['id'];
            }
            $aliases = $this->factory->tenant('cdr_link_aliases', $ctx);
            foreach ($aliases->where(['canonical_linkedid' => $linked]) as $alias) {
                $aliasIds[] = (string) $alias['id'];
                foreach ($events->where(['linkedid' => (string) ($alias['alias_linkedid'] ?? '')]) as $event) {
                    $eventIds[] = (string) $event['id'];
                }
            }
        }
        $events->purgeIds($eventIds);
        if ($aliasIds !== []) {
            $this->factory->tenant('cdr_link_aliases', $ctx)->purgeIds($aliasIds);
        }
    }

    private function cutoff(int $days): string
    {
        return $this->clock->now()->sub(new DateInterval('P' . $days . 'D'))->format('Y-m-d H:i:s.u');
    }
}
