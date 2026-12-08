<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/**
 * Canonical trees under CAPTAIN_DATADIR (default /var/lib/captainpbx).
 */
final class TenantMediaPaths
{
    public function dataRoot(): string
    {
        $env = getenv('CAPTAIN_DATADIR');
        if (is_string($env) && $env !== '') {
            return rtrim($env, '/');
        }

        return '/var/lib/captainpbx';
    }

    public function systemDesiredDir(): string
    {
        return $this->dataRoot() . '/system/desired';
    }

    public function systemDesiredFile(string $basename): string
    {
        $basename = basename(str_replace("\0", '', $basename));
        if ($basename === '' || $basename === '.' || $basename === '..') {
            throw new \InvalidArgumentException('Invalid desired-state file');
        }

        return $this->systemDesiredDir() . '/' . $basename;
    }

    public function tenantRoot(string $tenantId): string
    {
        $this->assertTenantId($tenantId);

        return $this->dataRoot() . '/tenants/' . $tenantId;
    }

    public function promptsDir(string $tenantId, string $promptId): string
    {
        $this->assertTenantId($tenantId);
        $this->assertUlid($promptId);

        return $this->tenantRoot($tenantId) . '/prompts/' . $promptId;
    }

    public function mohDir(string $tenantId, string $classId): string
    {
        $this->assertTenantId($tenantId);
        $this->assertUlid($classId);

        return $this->tenantRoot($tenantId) . '/moh/' . $classId;
    }

    public function recordingsDir(string $tenantId): string
    {
        $this->assertTenantId($tenantId);

        return $this->tenantRoot($tenantId) . '/recordings';
    }

    public function ensureDir(string $dir): string
    {
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create media directory');
        }

        return $dir;
    }

    /**
     * Asterisk (asterisk:asterisk) must Playback tenant prompts. PHP writes them as the
     * app user with 0750 dirs, which blocks that. Other-execute on the path + world-read
     * on the wav is enough; sibling dirs like recordings stay 0750.
     */
    public function allowAsteriskPlayback(string $fileOrDir): void
    {
        $path = str_replace("\0", '', $fileOrDir);
        if ($path === '' || !str_starts_with($path, $this->dataRoot())) {
            return;
        }
        if (is_file($path)) {
            @chmod($path, 0644);
            $path = dirname($path);
        }
        $stop = rtrim($this->dataRoot(), '/');
        $guard = 0;
        while ($path !== '' && $path !== '/' && $path !== $stop && $guard++ < 16) {
            if (is_dir($path)) {
                @chmod($path, 0751);
            }
            $parent = dirname($path);
            if ($parent === $path) {
                break;
            }
            $path = $parent;
        }
        if (is_dir($stop) && (fileperms($stop) & 0001) === 0) {
            @chmod($stop, 0751);
        }
    }

    /**
     * Music-on-hold mode=files calls opendir() on the class directory. Parents stay
     * traverse-only (0751); the leaf class dir must be world-readable (0755).
     */
    public function allowAsteriskMohDir(string $dir): void
    {
        $dir = str_replace("\0", '', $dir);
        if ($dir === '' || !is_dir($dir)) {
            return;
        }
        $this->allowAsteriskPlayback($dir);
        @chmod($dir, 0755);
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . '/' . $name;
            if (is_file($path)) {
                @chmod($path, 0644);
            }
        }
    }

    /**
     * MixMonitor runs as asterisk:asterisk. PHP creates 0750 captain:captain dirs.
     * 0775 is group-write only; asterisk is not in group captain, so other-write (0777)
     * is required or the wav is never created and the archive stays empty.
     */
    public function allowAsteriskRecord(string $dir): void
    {
        $this->ensureDir($dir);
        $this->allowAsteriskPlayback($dir);
        @chmod($dir, 0777);
    }

    /** Fail closed: path must stay under the given base. */
    public function assertUnder(string $base, string $full): string
    {
        $base = rtrim(str_replace("\0", '', $base), '/');
        $full = str_replace("\0", '', $full);
        $realBase = realpath($base) ?: $base;
        $realFull = realpath($full) ?: $full;
        if (!str_starts_with($realFull, rtrim($realBase, '/') . '/') && $realFull !== rtrim($realBase, '/')) {
            throw new \RuntimeException('Invalid media path');
        }

        return $full;
    }

    /**
     * Playback without an extension prefers a native sibling (sln16) over wav.
     * After a prompt is replaced, that leftover file is the old announcement.
     */
    public function dropPlaybackSidecars(string $file): void
    {
        $dir = dirname($file);
        $base = pathinfo($file, PATHINFO_FILENAME);
        $keep = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($dir === '' || $base === '' || preg_match('/^[A-Za-z0-9._-]+$/', $base) !== 1) {
            return;
        }
        foreach (['sln', 'sln16', 'sln48', 'ulaw', 'alaw', 'gsm', 'g722', 'g729', 'wav16'] as $ext) {
            if ($ext === $keep) {
                continue;
            }
            $sib = $dir . '/' . $base . '.' . $ext;
            if (is_file($sib)) {
                @unlink($sib);
            }
        }
    }

    private function assertTenantId(string $tenantId): void
    {
        if ($tenantId === '' || str_contains($tenantId, '..') || str_contains($tenantId, '/') || str_contains($tenantId, "\0")) {
            throw new \InvalidArgumentException('Invalid tenant id');
        }
    }

    private function assertUlid(string $id): void
    {
        if ($id === '' || str_contains($id, '..') || str_contains($id, '/') || str_contains($id, "\0")) {
            throw new \InvalidArgumentException('Invalid media id');
        }
    }
}
