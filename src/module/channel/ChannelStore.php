<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Channel;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * On-box paths for channel cache, staging tarballs, and versioned module trees.
 */
final class ChannelStore
{
    public function __construct(
        #[Autowire('%captain.data_dir%')]
        private readonly string $dataDir,
    ) {
    }

    public function root(): string
    {
        return rtrim($this->dataDir, '/') . '/module-store';
    }

    public function channelDir(): string
    {
        return $this->root() . '/channel';
    }

    public function cachedIndexPath(): string
    {
        return $this->channelDir() . '/index.json';
    }

    public function checkedAtPath(): string
    {
        return $this->channelDir() . '/checked_at';
    }

    public function stagingDir(): string
    {
        return $this->root() . '/staging';
    }

    public function stagingTarball(string $id, string $version): string
    {
        return $this->stagingDir() . '/' . $id . '-' . $version . '.tar.gz';
    }

    public function moduleVersionDir(string $id, string $version): string
    {
        return $this->root() . '/' . $id . '/' . $version;
    }

    public function rollbackDir(string $id, string $version): string
    {
        return $this->moduleVersionDir($id, $version) . '/rollback';
    }

    /**
     * @return list<string>
     */
    public function storedVersions(string $id): array
    {
        $dir = $this->root() . '/' . $id;
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..' || $name === 'rollback') {
                continue;
            }
            if (is_dir($dir . '/' . $name)) {
                $out[] = $name;
            }
        }
        usort($out, static fn (string $a, string $b): int => Semver::compare($a, $b));

        return $out;
    }

    public function previousStored(string $id, string $current): ?string
    {
        $older = [];
        foreach ($this->storedVersions($id) as $version) {
            if (Semver::compare($version, $current) < 0) {
                $older[] = $version;
            }
        }

        return $older === [] ? null : $older[array_key_last($older)];
    }

    public function ensureWritable(): void
    {
        foreach ([$this->root(), $this->channelDir(), $this->stagingDir()] as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new \RuntimeException('Cannot create module-store directory: ' . $dir);
            }
        }
    }
}
