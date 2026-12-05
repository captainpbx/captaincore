<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/**
 * Optional extra for a SpeechSynthesizer that counts usage: returns a copy that knows which module
 * and item the speech is for.
 */
interface SpeechUsageSource
{
    public function forSource(string $module, string $type, string $id): SpeechSynthesizer;
}
