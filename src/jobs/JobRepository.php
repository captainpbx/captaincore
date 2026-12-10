<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

use CaptainPbx\CaptainCore\Database\Clock;
use CaptainPbx\CaptainCore\Database\Repository\Records;
use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Ulid;

final class JobRepository
{
    public const SCHEDULES = 'captaincore_job_schedules';
    public const RUNS = 'captaincore_job_runs';
    public const SCOPE_PLATFORM = 'platform';

    public function __construct(
        private readonly RecordsFactory $factory,
        private readonly Clock $clock,
    ) {
    }

    public function schedules(): Records
    {
        return $this->factory->system(self::SCHEDULES);
    }

    public function runs(): Records
    {
        return $this->factory->system(self::RUNS);
    }

    /**
     * @return array<string, mixed>
     */
    public function ensureSchedule(JobType $type, string $scopeKey = self::SCOPE_PLATFORM): array
    {
        $existing = $this->schedules()->where(['type_id' => $type->id, 'scope_key' => $scopeKey]);
        if ($existing !== []) {
            if ($type->manualOnly && (int) ($existing[0]['enabled'] ?? 0) === 1) {
                $this->schedules()->update((string) $existing[0]['id'], ['enabled' => 0]);
                $existing[0]['enabled'] = 0;
            }

            return $existing[0];
        }
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        $id = $this->schedules()->insert([
            'type_id' => $type->id,
            'scope_key' => $scopeKey,
            'schedule' => $type->defaultSchedule,
            'enabled' => $type->manualOnly ? 0 : 1,
            'skip_if_running' => $type->skipIfRunning ? 1 : 0,
            'timeout_seconds' => $type->timeoutSeconds,
            'next_run_at' => $now,
            'last_run_at' => null,
        ]);
        $row = $this->schedules()->find($id);
        if ($row === null) {
            return ['id' => $id, 'type_id' => $type->id, 'scope_key' => $scopeKey];
        }

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function due(string $now): array
    {
        return $this->schedules()->filter(
            [
                ['enabled', '=', 1],
                ['next_run_at', '<=', $now],
            ],
            'next_run_at',
            'ASC',
            100,
        );
    }

    public function runningCount(string $scheduleId, ?string $exceptRunId = null): int
    {
        $n = 0;
        foreach ($this->runs()->where(['schedule_id' => $scheduleId, 'status' => 'running']) as $row) {
            if ($exceptRunId !== null && (string) $row['id'] === $exceptRunId) {
                continue;
            }
            if ($this->abandoned($row)) {
                // The worker stopped mid-run (restart, crash): close it so the schedule is not blocked forever.
                $this->mark((string) $row['id'], 'failed', 'Stopped without finishing (the job worker restarted or the run hung)', false, true);
                continue;
            }
            $n++;
        }

        return $n;
    }

    /** A run still "running" long after its time limit can no longer be running. */
    private function abandoned(array $row): bool
    {
        $started = strtotime((string) ($row['started_at'] ?? $row['created_at'] ?? '') . ' UTC');
        if ($started === false) {
            return false;
        }
        $limit = max(60, (int) ($row['timeout_seconds'] ?? 120));

        return time() - $started > 2 * $limit + 60;
    }

    /**
     * @return array<string, mixed>
     */
    public function createRun(array $schedule): array
    {
        $id = Ulid::generate();
        $this->runs()->insert([
            'id' => $id,
            'schedule_id' => (string) $schedule['id'],
            'type_id' => (string) $schedule['type_id'],
            'scope_key' => (string) $schedule['scope_key'],
            'status' => 'queued',
            'message' => null,
            'timeout_seconds' => (int) $schedule['timeout_seconds'],
            'started_at' => null,
            'finished_at' => null,
        ]);
        $row = $this->runs()->find($id);

        return $row ?? ['id' => $id, 'status' => 'queued'];
    }

    public function mark(string $runId, string $status, ?string $message = null, bool $started = false, bool $finished = false): void
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        $data = ['status' => $status, 'message' => $message];
        if ($started) {
            $data['started_at'] = $now;
        }
        if ($finished) {
            $data['finished_at'] = $now;
        }
        $this->runs()->update($runId, $data);
    }

    public function touchSchedule(string $scheduleId, string $nextRunAt): void
    {
        $this->schedules()->update($scheduleId, [
            'last_run_at' => $this->clock->now()->format('Y-m-d H:i:s.u'),
            'next_run_at' => $nextRunAt,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentRuns(int $limit = 20): array
    {
        return $this->runs()->filter([], 'created_at', 'DESC', $limit);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lastRunFor(string $scheduleId): ?array
    {
        $rows = $this->runs()->filter(
            [['schedule_id', '=', $scheduleId]],
            'created_at',
            'DESC',
            1,
        );

        return $rows[0] ?? null;
    }
}
