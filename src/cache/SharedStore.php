<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Cache;

/**
 * Small shared key/value and list store for hand-offs between PHP and the product's local
 * services (Node bridges, workers). Values are JSON objects; keys live under "captain:shared:".
 */
interface SharedStore
{
    /** @param array<string, mixed> $value */
    public function put(string $key, array $value, int $ttlSeconds): void;

    /** @return array<string, mixed>|null */
    public function get(string $key): ?array;

    public function delete(string $key): void;

    /** @param array<string, mixed> $value */
    public function push(string $list, array $value): void;

    /**
     * Removes and returns up to $max items, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public function drain(string $list, int $max = 100): array;
}
