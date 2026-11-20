<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database;

final class TransactionManager
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function run(callable $fn): mixed
    {
        return $this->connection->transactional($fn);
    }
}
