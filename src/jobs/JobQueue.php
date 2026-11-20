<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

interface JobQueue
{
    /**
     * @param array{run_id: string, schedule_id: string, type_id: string, scope_key: string, timeout_seconds: int} $payload
     */
    public function push(array $payload): void;
}
