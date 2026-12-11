<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

final class JobQueueFactory
{
    public static function create(
        string $environment,
        string $redisUrl,
    ): JobQueue {
        if ($environment === 'test') {
            return new MemoryJobQueue();
        }

        return new BullmqJobQueue($redisUrl);
    }
}
