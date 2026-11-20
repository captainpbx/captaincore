<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

use RuntimeException;

/**
 * Writes pack payload under a root directory (streaming-friendly file API).
 */
final class PackSink
{
    public function __construct(
        private readonly string $root,
    ) {
        if (!is_dir($this->root) && !mkdir($this->root, 0750, true) && !is_dir($this->root)) {
            throw new RuntimeException('Cannot create pack sink: ' . $this->root);
        }
    }

    public function root(): string
    {
        return $this->root;
    }

    public function writeJson(string $relativePath, mixed $data): void
    {
        $this->write($relativePath, json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    public function write(string $relativePath, string $contents): void
    {
        $path = $this->resolve($relativePath);
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create directory: ' . $dir);
        }
        if (file_put_contents($path, $contents) === false) {
            throw new RuntimeException('Cannot write: ' . $path);
        }
    }

    public function writeFile(string $relativePath, string $sourcePath): void
    {
        $path = $this->resolve($relativePath);
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create directory: ' . $dir);
        }
        if (!copy($sourcePath, $path)) {
            throw new RuntimeException('Cannot copy into pack: ' . $relativePath);
        }
    }

    private function resolve(string $relativePath): string
    {
        $rel = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($rel === '' || str_contains($rel, '..')) {
            throw new RuntimeException('Invalid pack path');
        }

        return $this->root . '/' . $rel;
    }
}
