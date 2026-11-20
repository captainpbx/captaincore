<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Storage;

use RuntimeException;

final class LocalObjectStorage implements ObjectStorage
{
    private readonly string $root;

    public function __construct(string $root)
    {
        $root = rtrim($root, '/');
        if ($root === '') {
            throw new RuntimeException('Local object storage root is required');
        }
        $this->root = $root;
        if (!is_dir($this->root) && !mkdir($this->root, 0750, true) && !is_dir($this->root)) {
            throw new RuntimeException('Cannot create local storage root: ' . $this->root);
        }
    }

    public function driverId(): string
    {
        return 'local';
    }

    public function put(string $key, string $body, string $contentType = 'application/octet-stream'): void
    {
        $path = $this->path($key);
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create directory for key');
        }
        if (file_put_contents($path, $body) === false) {
            throw new RuntimeException('Local put failed');
        }
    }

    public function get(string $key): string
    {
        $path = $this->path($key);
        if (!is_file($path)) {
            throw new RuntimeException('Object not found: ' . $key);
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Local get failed');
        }

        return $raw;
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path)) {
            unlink($path);
        }
    }

    public function exists(string $key): bool
    {
        return is_file($this->path($key));
    }

    public function size(string $key): ?int
    {
        $path = $this->path($key);
        if (!is_file($path)) {
            return null;
        }
        $n = filesize($path);

        return $n === false ? null : (int) $n;
    }

    public function list(string $prefix = ''): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS));
        $prefix = ltrim($prefix, '/');
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $rel = ltrim(substr($file->getPathname(), strlen($this->root)), '/');
            if ($prefix === '' || str_starts_with($rel, $prefix)) {
                $out[] = $rel;
            }
        }
        sort($out);

        return $out;
    }

    private function path(string $key): string
    {
        $key = ltrim(str_replace('\\', '/', $key), '/');
        if ($key === '' || str_contains($key, '..')) {
            throw new RuntimeException('Invalid object key');
        }

        return $this->root . '/' . $key;
    }
}
