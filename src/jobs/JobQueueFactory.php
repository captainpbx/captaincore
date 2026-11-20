<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

use CaptainPbx\CaptainCore\Ops\ExternalCommandRunner;

final class JobQueueFactory
{
    public static function create(
        string $environment,
        string $captaincoreRoot,
        string $redisUrl,
        ExternalCommandRunner $runner,
    ): JobQueue {
        if ($environment === 'test') {
            return new MemoryJobQueue();
        }

        return new BullmqJobQueue(
            rtrim($captaincoreRoot, '/') . '/jobs-worker/enqueue.js',
            $redisUrl,
            $runner,
        );
    }
}
