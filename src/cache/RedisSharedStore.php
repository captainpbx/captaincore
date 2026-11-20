<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Cache;

use Redis;
use RuntimeException;

final class RedisSharedStore implements SharedStore
{
    public const PREFIX = 'captain:shared:';

    private ?Redis $redis = null;

    public function __construct(
        private readonly string $redisUrl,
    ) {
    }

    public function put(string $key, array $value, int $ttlSeconds): void
    {
        $this->client()->setex(self::PREFIX . $key, max(1, $ttlSeconds), json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function get(string $key): ?array
    {
        $raw = $this->client()->get(self::PREFIX . $key);
        $d = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($d) ? $d : null;
    }

    public function delete(string $key): void
    {
        $this->client()->del(self::PREFIX . $key);
    }

    public function push(string $list, array $value): void
    {
        $r = $this->client();
        $r->rPush(self::PREFIX . $list, json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $r->expire(self::PREFIX . $list, 86400);
    }

    public function drain(string $list, int $max = 100): array
    {
        $out = [];
        $r = $this->client();
        for ($i = 0; $i < max(1, $max); ++$i) {
            $raw = $r->lPop(self::PREFIX . $list);
            if (!is_string($raw)) {
                break;
            }
            $d = json_decode($raw, true);
            if (is_array($d)) {
                $out[] = $d;
            }
        }

        return $out;
    }

    private function client(): Redis
    {
        if ($this->redis instanceof Redis) {
            return $this->redis;
        }
        $parts = parse_url($this->redisUrl);
        if ($parts === false) {
            throw new RuntimeException('Invalid REDIS_URL for shared store');
        }
        $r = new Redis();
        if (!$r->connect($parts['host'] ?? '127.0.0.1', (int) ($parts['port'] ?? 6379), 1.5)) {
            throw new RuntimeException('Cannot connect to Redis for shared store');
        }
        if (isset($parts['pass']) && $parts['pass'] !== '') {
            $r->auth($parts['pass']);
        }
        if (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') {
            $r->select((int) ltrim($parts['path'], '/'));
        }

        return $this->redis = $r;
    }
}
