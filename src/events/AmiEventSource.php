<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

interface AmiEventSource
{
    /**
     * Persist one AMI event into the durable (or test) buffer.
     *
     * @param array<string, string> $headers
     */
    public function append(string $event, array $headers, string $ts): int;

    /**
     * @return list<AmiEventRow>
     */
    public function fetchAfter(int $lastId, int $limit): array;

    public function maxId(): int;

    /**
     * Drop already-ingested rows older than $olderThan (id <= $throughId).
     */
    public function discardIngestedBefore(int $throughId, string $olderThan): int;
}
