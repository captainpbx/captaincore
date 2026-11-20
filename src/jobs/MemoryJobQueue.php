<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

final class MemoryJobQueue implements JobQueue
{
    /** @var list<array{run_id: string, schedule_id: string, type_id: string, scope_key: string, timeout_seconds: int}> */
    private array $jobs = [];

    public function push(array $payload): void
    {
        $this->jobs[] = $payload;
    }

    /**
     * @return list<array{run_id: string, schedule_id: string, type_id: string, scope_key: string, timeout_seconds: int}>
     */
    public function all(): array
    {
        return $this->jobs;
    }

    public function clear(): void
    {
        $this->jobs = [];
    }
}
