<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Privileged OS verbs. PHP never sudo; the appliance agent does.
 */
interface SystemAgent
{
    public function available(): bool;

    /**
     * @param array<string, scalar> $args
     */
    public function call(string $verb, array $args = []): SystemAgentResult;
}
