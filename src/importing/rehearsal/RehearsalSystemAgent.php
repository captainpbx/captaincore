<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing\Rehearsal;

use CaptainPbx\CaptainCore\Importing\Rehearsal;
use CaptainPbx\CaptainCore\Ops\SystemAgent;
use CaptainPbx\CaptainCore\Ops\SystemAgentResult;

final class RehearsalSystemAgent implements SystemAgent
{
    public function __construct(
        private readonly SystemAgent $inner,
        private readonly Rehearsal $rehearsal,
    ) {
    }

    public function available(): bool
    {
        return $this->inner->available();
    }

    public function call(string $verb, array $args = []): SystemAgentResult
    {
        if ($this->rehearsal->active()) {
            $this->rehearsal->hold('system_agent', $verb);

            return new SystemAgentResult(false, '', 'held during rehearsal');
        }

        return $this->inner->call($verb, $args);
    }
}
