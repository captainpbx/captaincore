<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

/** Raw AMI event frame buffered for checkpointed ingest (same pattern as CEL). */
final readonly class AmiEventRow
{
    /**
     * @param array<string, string> $headers AMI key/value headers (Event, Mailbox, Waiting, …)
     */
    public function __construct(
        public int $id,
        public string $event,
        public string $ts,
        public array $headers,
    ) {
    }
}
