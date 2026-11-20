<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

use CaptainPbx\CaptainCore\Ops\ExternalCommandRunner;
use RuntimeException;

/**
 * Enqueue via jobs-worker/enqueue.js (BullMQ). CLI-only - php-fpm cannot exec.
 */
final class BullmqJobQueue implements JobQueue
{
    public function __construct(
        private readonly string $enqueueScript,
        private readonly string $redisUrl,
        private readonly ExternalCommandRunner $runner,
        private readonly string $nodeBin = '/usr/bin/node',
    ) {
    }

    public function push(array $payload): void
    {
        if (!is_file($this->enqueueScript)) {
            throw new RuntimeException('jobs-worker enqueue.js is missing: ' . $this->enqueueScript);
        }
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $stdout = [];
        $code = $this->runner->run(
            [$this->nodeBin, $this->enqueueScript, $json],
            false,
            $stdout,
        );
        if ($code !== 0) {
            throw new RuntimeException(implode("\n", $stdout) ?: 'BullMQ enqueue failed');
        }
    }

    public function redisUrl(): string
    {
        return $this->redisUrl;
    }
}
