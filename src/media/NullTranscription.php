<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

final class NullTranscription implements TranscriptionRequest, TranscriptLookup
{
    public function enqueue(string $tenantId, string $sourceType, string $sourceId, string $audioLocator): void
    {
    }

    public function supported(): bool
    {
        return false;
    }

    public function get(string $tenantId, string $sourceType, string $sourceId): ?array
    {
        return null;
    }
}
