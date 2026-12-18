<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing\Rehearsal;

use CaptainPbx\CaptainCore\Importing\Rehearsal;
use CaptainPbx\CaptainCore\Jobs\JobQueue;

final class RehearsalJobQueue implements JobQueue
{
    public function __construct(
        private readonly JobQueue $inner,
        private readonly Rehearsal $rehearsal,
    ) {
    }

    public function push(array $payload): void
    {
        if ($this->rehearsal->active()) {
            $this->rehearsal->hold('job_queue', (string) ($payload['type_id'] ?? 'job'));

            return;
        }
        $this->inner->push($payload);
    }
}
