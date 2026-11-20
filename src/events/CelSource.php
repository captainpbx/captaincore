<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

interface CelSource
{
    /**
     * @return list<CelRow>
     */
    public function fetchAfter(int $lastId, int $limit): array;

    public function maxId(): int;

    /**
     * Drop already-ingested CEL whose event time is older than $olderThan.
     * Must not delete rows with id > $throughId (not ingested yet).
     */
    public function discardIngestedBefore(int $throughId, string $olderThan): int;
}
