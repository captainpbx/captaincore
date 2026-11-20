<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Cache;

/** In-process store for tests. */
final class MemorySharedStore implements SharedStore
{
    /** @var array<string, array<string, mixed>> */
    public array $values = [];

    /** @var array<string, list<array<string, mixed>>> */
    public array $lists = [];

    public function put(string $key, array $value, int $ttlSeconds): void
    {
        $this->values[$key] = $value;
    }

    public function get(string $key): ?array
    {
        return $this->values[$key] ?? null;
    }

    public function delete(string $key): void
    {
        unset($this->values[$key]);
    }

    public function push(string $list, array $value): void
    {
        $this->lists[$list][] = $value;
    }

    public function drain(string $list, int $max = 100): array
    {
        $out = array_slice($this->lists[$list] ?? [], 0, max(1, $max));
        $this->lists[$list] = array_slice($this->lists[$list] ?? [], count($out));

        return $out;
    }
}
