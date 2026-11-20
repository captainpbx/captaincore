<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/**
 * Detect which Asterisk codec translators are installed on this appliance.
 *
 * WebRTC prefers Opus when codec_opus.so is present; otherwise falls back to
 * ulaw/alaw so browser phones still bridge to desk/softphone endpoints.
 */
final class AsteriskCodecCapabilities
{
    private const DEFAULT_MODULE_DIRS = [
        '/usr/lib/asterisk/modules',
        '/usr/lib64/asterisk/modules',
    ];

    public function __construct(
        private readonly ?string $modulesDir = null,
    ) {
    }

    public function hasOpusTranscoder(): bool
    {
        foreach ($this->moduleDirs() as $dir) {
            if ($this->moduleFileExists($dir . '/codec_opus.so')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Desired WebRTC allow= list. Keeps opus in the product default; strips it
     * at emit time when the transcoder module is not installed yet.
     */
    public function webrtcAllowList(string $requested = 'opus,ulaw,alaw'): string
    {
        $parts = [];
        foreach (explode(',', $requested) as $codec) {
            $codec = strtolower(trim($codec));
            if ($codec === '' || !preg_match('/^[a-z0-9]+$/', $codec)) {
                continue;
            }
            if ($codec === 'opus' && !$this->hasOpusTranscoder()) {
                continue;
            }
            if (!in_array($codec, $parts, true)) {
                $parts[] = $codec;
            }
        }
        if ($parts === []) {
            return 'ulaw,alaw';
        }
        if (!$this->hasOpusTranscoder()) {
            // Prefer PSTN-friendly codecs when Opus cannot be transcoded.
            usort($parts, static function (string $a, string $b): int {
                $rank = static fn (string $c): int => match ($c) {
                    'ulaw' => 0,
                    'alaw' => 1,
                    'g722' => 2,
                    default => 5,
                };

                return $rank($a) <=> $rank($b);
            });
        }

        return implode(',', $parts);
    }

    /** Default codecs stored on new browser-phone devices (Opus remains the product intent). */
    public static function webrtcDesiredCodecs(): string
    {
        return 'opus,ulaw,alaw';
    }

    /**
     * @return list<string>
     */
    private function moduleDirs(): array
    {
        $env = getenv('CAPTAIN_ASTERISK_MODULES_DIR');
        if (is_string($env) && $env !== '') {
            return [$env];
        }
        if ($this->modulesDir !== null && $this->modulesDir !== '') {
            return [$this->modulesDir];
        }

        return self::DEFAULT_MODULE_DIRS;
    }

    /**
     * PHP-FPM open_basedir excludes /usr/lib/asterisk - never let that become a user-facing warning.
     */
    private function moduleFileExists(string $path): bool
    {
        try {
            // @ - open_basedir / missing path must not become ErrorException under APP_DEBUG.
            return @is_file($path);
        } catch (\Throwable) {
            return false;
        }
    }
}
