<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/** Compile-time MixMonitor options for one tenant (notice, split channels, office master). */
final readonly class RecordingPolicySnapshot
{
    public function __construct(
        public string $notice,
        public ?string $promptPlaybackPath,
        public bool $splitChannels,
        public string $master = 'follow',
    ) {
    }
}
