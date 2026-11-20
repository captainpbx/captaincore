<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

use RuntimeException;
use Throwable;

/**
 * Run one queued job instance. Invoked by BullMQ workers (one PHP process per job).
 */
final class JobExecutor
{
    /** @param iterable<JobHandler> $handlers */
    public function __construct(
        private readonly JobRepository $jobs,
        private readonly iterable $handlers,
    ) {
    }

    public function execute(string $runId): string
    {
        $run = $this->jobs->runs()->find($runId);
        if ($run === null) {
            throw new RuntimeException('Unknown job run ' . $runId);
        }
        $status = (string) ($run['status'] ?? '');
        if (in_array($status, ['ok', 'skipped'], true)) {
            return (string) ($run['message'] ?? $status);
        }
        $scheduleId = (string) $run['schedule_id'];
        $typeId = (string) $run['type_id'];
        $schedule = $this->jobs->schedules()->find($scheduleId);
        $skip = $schedule !== null && (int) ($schedule['skip_if_running'] ?? 1) === 1;
        if ($skip && $this->jobs->runningCount($scheduleId, $runId) > 0) {
            $this->jobs->mark($runId, 'skipped', 'previous run still in progress', false, true);

            return 'skipped';
        }
        if ($status !== 'running') {
            $this->jobs->mark($runId, 'running', null, true, false);
        }
        try {
            $handler = $this->handlerFor($typeId);
            $message = $handler->handle($runId, (string) $run['scope_key']);
            $this->jobs->mark($runId, 'ok', $message, false, true);

            return $message;
        } catch (Throwable $e) {
            $this->jobs->mark($runId, 'failed', $e->getMessage(), false, true);
            throw $e;
        }
    }

    private function handlerFor(string $typeId): JobHandler
    {
        foreach ($this->handlers as $handler) {
            if ($handler->jobTypeId() === $typeId) {
                return $handler;
            }
        }

        throw new RuntimeException('No handler for job type ' . $typeId);
    }
}
