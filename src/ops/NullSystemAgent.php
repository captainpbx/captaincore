<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/** PHPUnit / non-appliance: pretends the agent is absent without touching the host. */
final class NullSystemAgent implements SystemAgent
{
    public function available(): bool
    {
        return false;
    }

    public function call(string $verb, array $args = []): SystemAgentResult
    {
        return SystemAgentResult::unavailable('system-agent is disabled in this environment');
    }
}
