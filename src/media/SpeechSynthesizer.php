<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/**
 * Text-to-speech for prompts that are built per call (reminders, notices).
 * The Null adapter reports itself as unavailable so callers can fall back to recorded prompts.
 */
interface SpeechSynthesizer
{
    /** True when a speech vendor is configured and enabled for this tenant. */
    public function available(string $tenantId): bool;

    /**
     * Voices callers can pick from, grouped by language code (e.g. "en", "es").
     *
     * @return list<array{id: string, label: string, language: string, gender?: string}>
     */
    public function voices(): array;

    /**
     * Write an 8 kHz mono WAV of $text to $destPath. Returns false when synthesis failed.
     */
    public function synthesize(string $tenantId, string $text, string $voice, string $destPath): bool;
}
