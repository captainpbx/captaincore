<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

interface JobHandler
{
    public function jobTypeId(): string;

    /**
     * @return string Status message stored on the run row
     */
    public function handle(string $runId, string $scopeKey): string;
}
