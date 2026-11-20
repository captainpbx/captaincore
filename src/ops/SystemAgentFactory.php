<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

final class SystemAgentFactory
{
    public static function create(string $environment, string $socketPath): SystemAgent
    {
        if ($environment === 'test') {
            return new NullSystemAgent();
        }

        return new UnixSystemAgent($socketPath !== '' ? $socketPath : UnixSystemAgent::DEFAULT_SOCKET);
    }
}
