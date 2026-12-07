<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/** Test double: writes a short silent WAV and remembers what it was asked to say. */
final class FakeSpeechSynthesizer implements SpeechSynthesizer
{
    /** @var list<string> */
    public array $spoken = [];

    public bool $up = true;

    /** PCM frames at 8 kHz (800 ≈ 0.1 s). */
    public int $pcmFrames = 800;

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
        $frames = max(1, $this->pcmFrames);
        $samples = str_repeat("\0\0", $frames);
        $wav = 'RIFF' . pack('V', 36 + strlen($samples)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            . 'data' . pack('V', strlen($samples)) . $samples;

        return file_put_contents($destPath, $wav) !== false;
    }
}
