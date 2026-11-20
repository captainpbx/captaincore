<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

final class NullSpeechSynthesizer implements SpeechSynthesizer
{
    public function available(string $tenantId): bool
    {
        return false;
    }

    public function voices(): array
    {
        return [];
    }

    public function synthesize(string $tenantId, string $text, string $voice, string $destPath): bool
    {
        return false;
    }
}
