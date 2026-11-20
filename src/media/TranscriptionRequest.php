<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/** Enqueue speech-to-text. Null adapter when speech-to-text is off. */
interface TranscriptionRequest
{
    public function enqueue(string $tenantId, string $sourceType, string $sourceId, string $audioLocator): void;

    /** False for the Null adapter so callers never mark rows pending. */
    public function supported(): bool;
}
