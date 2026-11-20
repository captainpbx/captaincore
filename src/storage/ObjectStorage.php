<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Storage;

interface ObjectStorage
{
    public function put(string $key, string $body, string $contentType = 'application/octet-stream'): void;

    public function get(string $key): string;

    public function delete(string $key): void;

    public function exists(string $key): bool;

    /** @return list<string> */
    public function list(string $prefix = ''): array;

    /** Object size in bytes, or null when unknown / missing. */
    public function size(string $key): ?int;

    public function driverId(): string;
}
