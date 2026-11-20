<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs\Handler;

use CaptainPbx\CaptainCore\Events\EventManager;
use CaptainPbx\CaptainCore\Jobs\JobHandler;

final class EventsIngestJobHandler implements JobHandler
{
    public function __construct(
        private readonly EventManager $events,
    ) {
    }

    public function jobTypeId(): string
    {
        return 'events-ingest';
    }

    public function handle(string $runId, string $scopeKey): string
    {
        $result = $this->events->runOnce();

        return sprintf(
            'cel_processed=%d cel_lag=%d ami_processed=%d ami_lag=%d',
            $result['processed'],
            $result['lag'],
            $result['ami_processed'] ?? 0,
            $result['ami_lag'] ?? 0,
        );
    }
}
