<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs\Handler;

use CaptainPbx\CaptainCore\Jobs\JobHandler;
use CaptainPbx\CaptainCore\Module\Channel\ModuleChannelService;

final class ModuleChannelCheckJobHandler implements JobHandler
{
    public function __construct(
        private readonly ModuleChannelService $channel,
    ) {
    }

    public function jobTypeId(): string
    {
        return 'module-channel-check';
    }

    public function handle(string $runId, string $scopeKey): string
    {
        try {
            $result = $this->channel->check();

            return sprintf('channel updates=%d source=%s', (int) $result['updates'], (string) $result['source']);
        } catch (\Throwable $e) {
            // Unpublished / private channel URL is expected on many hosts - do not fail the job.
            return 'channel unavailable: ' . $e->getMessage();
        }
    }
}
