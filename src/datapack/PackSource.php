<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

use RuntimeException;

final class PackSource
{
    public function __construct(
        private readonly string $root,
    ) {
        if (!is_dir($this->root)) {
            throw new RuntimeException('Pack source missing: ' . $this->root);
        }
    }

    public function root(): string
    {
        return $this->root;
    }

    public function exists(string $relativePath): bool
    {
        return is_file($this->resolve($relativePath));
    }

    public function read(string $relativePath): string
    {
        $path = $this->resolve($relativePath);
        if (!is_file($path)) {
            throw new RuntimeException('Missing pack file: ' . $relativePath);
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Cannot read: ' . $relativePath);
        }

        return $raw;
    }

    public function readJson(string $relativePath): mixed
    {
        return json_decode($this->read($relativePath), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    public function listFiles(string $subdir = ''): array
    {
        $base = $subdir === '' ? $this->root : $this->resolve($subdir);
        if (!is_dir($base)) {
            return [];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $full = $file->getPathname();
            $rel = ltrim(substr($full, strlen($this->root)), '/');
            $out[] = $rel;
        }
        sort($out);

        return $out;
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
