<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database;

final class ConnectionFactory
{
    public function __construct(
        private readonly string $databaseUrl,
        private readonly QueryLogger $queryLogger,
    ) {
    }

    public function create(): Connection
    {
        return Connection::fromUrl($this->databaseUrl, $this->queryLogger);
    }
}
