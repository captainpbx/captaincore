<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/** Resolved MixMonitor / cloud object for one Asterisk linkedid. */
final readonly class RecordingRef
{
    public function __construct(
        public string $linkedid,
        public string $relativePath,
        public int $bytes,
        public int $durationMs,
        public string $location,
        public string $status,
        public bool $legalHold,
        public bool $encrypted,
        public string $transcriptStatus,
        public ?string $localPath,
        public ?string $cloudKey,
    ) {
    }

    public function playable(): bool
    {
        return $this->status === 'ready' && $this->bytes > 0
            && ($this->localPath !== null || $this->cloudKey !== null);
    }
}
