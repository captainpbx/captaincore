<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

use CaptainPbx\CaptainCore\Database\Clock;
use Throwable;

/**
 * Enqueue due schedules. Never executes handlers.
 */
final class DueScanner
{
    public function __construct(
        private readonly JobTypeCatalog $types,
        private readonly JobRepository $jobs,
        private readonly JobQueue $queue,
        private readonly ScheduleParser $parser,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Seed auto-scheduled platform types and enqueue due work.
     *
     * @return array{seeded: int, enqueued: int, skipped: int, failed: int}
     */
    public function scan(): array
    {
        $seeded = 0;
        foreach ($this->types->all() as $type) {
            if (!$type->autoSchedule || !$type->platformOnly) {
                continue;
            }
            $this->jobs->ensureSchedule($type);
            $seeded++;
        }
        $now = $this->clock->now();
        $nowSql = $now->format('Y-m-d H:i:s.u');
        $enqueued = 0;
        $skipped = 0;
        $failed = 0;
        foreach ($this->jobs->due($nowSql) as $schedule) {
            $type = $this->types->get((string) ($schedule['type_id'] ?? ''));
            if ($type !== null && $type->manualOnly) {
                $this->jobs->schedules()->update((string) $schedule['id'], ['enabled' => 0]);
                $skipped++;
                continue;
            }
            $skip = (int) ($schedule['skip_if_running'] ?? 1) === 1;
            if ($skip && $this->jobs->runningCount((string) $schedule['id']) > 0) {
                $this->advance($schedule, $now);
                $skipped++;
                continue;
            }
            $run = $this->jobs->createRun($schedule);
            $timeout = max(1, (int) ($schedule['timeout_seconds'] ?? 120));
            try {
                $this->queue->push([
                    'run_id' => (string) $run['id'],
                    'schedule_id' => (string) $schedule['id'],
                    'type_id' => (string) $schedule['type_id'],
                    'scope_key' => (string) $schedule['scope_key'],
                    'timeout_seconds' => $timeout,
                ]);
                $enqueued++;
            } catch (Throwable $e) {
                $this->jobs->mark((string) $run['id'], 'failed', $e->getMessage(), false, true);
                $failed++;
            }
            $this->advance($schedule, $now);
        }

        return ['seeded' => $seeded, 'enqueued' => $enqueued, 'skipped' => $skipped, 'failed' => $failed];
    }

    /**
     * @param array<string, mixed> $schedule
     */
    private function advance(array $schedule, \DateTimeImmutable $now): void
    {
        $expr = (string) ($schedule['schedule'] ?? 'every:1h');
        try {
            $next = $this->parser->nextAfter($expr, $now);
        } catch (Throwable) {
            $next = $now->add(new \DateInterval('PT1H'));
        }
        $this->jobs->touchSchedule((string) $schedule['id'], $next->format('Y-m-d H:i:s.u'));
    }
}
