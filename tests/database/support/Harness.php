<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database\Support;

use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\QueryLogger;
use CaptainPbx\CaptainCore\Database\Schema\Schema;
use CaptainPbx\CaptainCore\Database\Schema\SchemaCompiler;
use CaptainPbx\CaptainCore\Database\SystemClock;

final class Harness
{
    public function __construct(
        public readonly Connection $connection,
        public readonly Schema $schema,
        public readonly SystemClock $clock,
        public readonly QueryLogger $logger,
    ) {
    }

    public static function sqlite(bool $logQueries = true): self
    {
        $logger = new QueryLogger($logQueries);
        $connection = Connection::fromUrl('sqlite:///:memory:', $logger);
        $schema = new Schema($connection, new SchemaCompiler($connection));

        return new self($connection, $schema, new SystemClock(), $logger);
    }
}
