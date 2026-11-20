<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/** Test double: writes a short silent WAV and remembers what it was asked to say. */
final class FakeSpeechSynthesizer implements SpeechSynthesizer
{
    /** @var list<string> */
    public array $spoken = [];

    public bool $up = true;

    public function available(string $tenantId): bool
    {
        return $this->up;
    }

    public function voices(): array
    {
        return [['id' => 'test-voice-en', 'label' => 'Test voice', 'language' => 'en']];
    }

    public function synthesize(string $tenantId, string $text, string $voice, string $destPath): bool
    {
        if (!$this->up) {
            return false;
        }
        $this->spoken[] = $text;
        $dir = dirname($destPath);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            return false;
        }
        $samples = str_repeat("\0\0", 800);
        $wav = 'RIFF' . pack('V', 36 + strlen($samples)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            . 'data' . pack('V', strlen($samples)) . $samples;

        return file_put_contents($destPath, $wav) !== false;
    }
}
