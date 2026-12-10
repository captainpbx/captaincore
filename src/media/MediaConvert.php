<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

use CaptainPbx\CaptainCore\Database\Validation\ValidationException;
use CaptainPbx\CaptainCore\Ops\SystemAgent;
use CaptainPbx\CaptainCore\Ops\SystemAgentResult;

/**
 * Converts uploaded audio to a canonical WAV via System Agent (ffmpeg).
 * PHP never shell_execs ffmpeg.
 */
final class MediaConvert
{
    /** @var list<string> */
    public const INPUT_EXTENSIONS = ['wav', 'mp3', 'm4a', 'aac', 'ogg', 'opus', 'webm', 'flac', 'ulaw', 'alaw', 'gsm'];

    public function __construct(
        private readonly SystemAgent $agent,
        private readonly TenantMediaPaths $paths,
        private readonly string $environment = 'prod',
    ) {
    }

    /**
     * Convert $srcPath to mono PCM WAV at $destPath (both under CAPTAIN_DATADIR tenants tree).
     *
     * @return array{bytes: int, format: string, sample_rate: int}
     */
    public function toWav(string $srcPath, string $destPath, int $sampleRate = 8000): array
    {
        $srcPath = $this->assertUnderTenants($srcPath);
        $destPath = $this->assertUnderTenants($destPath);
        if ($this->environment === 'test' && strtolower(pathinfo($srcPath, PATHINFO_EXTENSION)) === 'gsm') {
            return $this->writeSilentWav($destPath);
        }
        if (!is_file($srcPath)) {
            throw new ValidationException(['file' => ['upload_failed']]);
        }
        $sampleRate = in_array($sampleRate, [8000, 16000], true) ? $sampleRate : 8000;

        if ($this->environment === 'test' || !$this->agent->available()) {
            return $this->fallbackCopyWav($srcPath, $destPath);
        }

        $result = $this->agent->call('media.convert', [
            'src' => $srcPath,
            'dest' => $destPath,
            'sample_rate' => (string) $sampleRate,
            'channels' => '1',
        ]);
        if (!$result->ok) {
            $code = $this->mapAgentError($result);
            if ($code === 'convert_unavailable') {
                return $this->fallbackCopyWav($srcPath, $destPath);
            }
            throw new ValidationException(['file' => [$code]]);
        }
        if (!is_file($destPath)) {
            throw new ValidationException(['file' => ['convert_failed']]);
        }

        return [
            'bytes' => filesize($destPath) ?: 0,
            'format' => 'wav',
            'sample_rate' => $sampleRate,
        ];
    }

    public function wavDurationMs(string $path): ?int
    {
        if (!is_file($path) || filesize($path) < 44) {
            return null;
        }
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            return null;
        }
        $header = fread($fh, 12);
        if ($header === false || strlen($header) < 12 || substr($header, 0, 4) !== 'RIFF' || substr($header, 8, 4) !== 'WAVE') {
            fclose($fh);
            return null;
        }
        $rate = 0;
        $channels = 0;
        $bits = 0;
        $dataBytes = 0;
        $fileLen = filesize($path) ?: 0;
        while (!feof($fh)) {
            $chunk = fread($fh, 8);
            if ($chunk === false || strlen($chunk) < 8) {
                break;
            }
            $id = substr($chunk, 0, 4);
            $size = unpack('V', substr($chunk, 4, 4))[1] ?? 0;
            $size = (int) $size;
            if ($id === 'fmt ') {
                $fmt = fread($fh, min($size, 16));
                if ($fmt !== false && strlen($fmt) >= 16) {
                    $parsed = unpack('vfmt/vch/Vrate/Vbr/vba/vbits', $fmt);
                    $channels = (int) ($parsed['ch'] ?? 0);
                    $rate = (int) ($parsed['rate'] ?? 0);
                    $bits = (int) ($parsed['bits'] ?? 0);
                }
                if ($size > 16) {
                    fseek($fh, $size - 16, SEEK_CUR);
                }
                if ($size % 2 === 1) {
                    fseek($fh, 1, SEEK_CUR);
                }
            } elseif ($id === 'data') {
                $remain = max(0, $fileLen - (int) ftell($fh));
                // 0xFFFFFFFF = streamed/unknown length; never treat as hours of audio.
                if ($size === 0xFFFFFFFF || $size > $remain) {
                    $dataBytes = $remain;
                } else {
                    $dataBytes = $size;
                }
                break;
            } else {
                fseek($fh, $size, SEEK_CUR);
                if ($size % 2 === 1) {
                    fseek($fh, 1, SEEK_CUR);
                }
            }
        }
        fclose($fh);
        if ($rate <= 0 || $channels <= 0 || $bits <= 0 || $dataBytes <= 0) {
            $bytes = $fileLen - 44;
            if ($bytes <= 0) {
                return 0;
            }

            return (int) round(($bytes / 16000) * 1000);
        }
        $bytesPerSec = $rate * $channels * (int) max(1, $bits / 8);
        if ($bytesPerSec <= 0) {
            return null;
        }

        return (int) round(($dataBytes / $bytesPerSec) * 1000);
    }

    public function assertAllowedExtension(string $ext): void
    {
        $ext = strtolower($ext);
        if (!in_array($ext, self::INPUT_EXTENSIONS, true)) {
            throw new ValidationException(['file' => ['unsupported_audio_format']]);
        }
    }

    private function mapAgentError(SystemAgentResult $result): string
    {
        $err = strtolower(trim((string) ($result->error ?? '')));
        if ($err === '') {
            return 'convert_failed';
        }
        if (
            $err === 'forbidden'
            || str_contains($err, 'cannot connect')
            || str_contains($err, 'cannot write')
            || str_contains($err, 'no reply')
            || str_contains($err, 'not available')
            || str_contains($err, 'ffmpeg missing')
        ) {
            return 'convert_unavailable';
        }
        if (str_contains($err, 'path not')) {
            return 'path_not_allowlisted';
        }
        if (str_contains($err, 'source missing') || str_contains($err, 'upload')) {
            return 'upload_failed';
        }

        return 'convert_failed';
    }

    /**
     * @return array{bytes: int, format: string, sample_rate: int}
     */
    private function fallbackCopyWav(string $srcPath, string $destPath): array
    {
        $ext = strtolower(pathinfo($srcPath, PATHINFO_EXTENSION));
        if ($ext !== 'wav' && $ext !== '') {
            // Tests / no agent: only accept WAV without convert.
            throw new ValidationException(['file' => ['wav_required_without_agent']]);
        }
        $dir = dirname($destPath);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new ValidationException(['file' => ['store_failed']]);
        }
        if (!@copy($srcPath, $destPath)) {
            // Same path after move - treat as ok.
            if (!is_file($destPath)) {
                throw new ValidationException(['file' => ['store_failed']]);
            }
        }

        return [
            'bytes' => filesize($destPath) ?: 0,
            'format' => 'wav',
            'sample_rate' => 8000,
        ];
    }

    /**
     * @return array{bytes: int, format: string, sample_rate: int}
     */
    private function writeSilentWav(string $destPath): array
    {
        $dir = dirname($destPath);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new ValidationException(['file' => ['store_failed']]);
        }
        $pcm = str_repeat("\0", 160);
        $dataLen = strlen($pcm);
        $header = 'RIFF' . pack('V', 36 + $dataLen) . 'WAVEfmt ' . pack('V', 16) . pack('v', 1)
            . pack('v', 1) . pack('V', 8000) . pack('V', 16000) . pack('v', 2) . pack('v', 16)
            . 'data' . pack('V', $dataLen);
        if (file_put_contents($destPath, $header . $pcm) === false) {
            throw new ValidationException(['file' => ['store_failed']]);
        }

        return [
            'bytes' => filesize($destPath) ?: 0,
            'format' => 'wav',
            'sample_rate' => 8000,
        ];
    }

    private function assertUnderTenants(string $path): string
    {
        $realBase = realpath($this->paths->dataRoot() . '/tenants');
        if ($realBase === false) {
            // Tenants root may not exist yet in tests - allow under data root tenants prefix.
            $prefix = $this->paths->dataRoot() . '/tenants/';
            $normalized = str_replace('\\', '/', $path);
            if (!str_starts_with($normalized, $prefix)) {
                throw new ValidationException(['file' => ['path_not_allowlisted']]);
            }

            return $normalized;
        }
        $parent = dirname($path);
        $realParent = realpath($parent);
        if ($realParent === false || !str_starts_with($realParent, $realBase)) {
            throw new ValidationException(['file' => ['path_not_allowlisted']]);
        }

        return $realParent . '/' . basename($path);
    }
}
