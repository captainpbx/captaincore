<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

use Redis;
use RedisException;
use RuntimeException;

/**
 * Tenant-scoped Redis presence: key + PUBLISH captain:presence:{tenantId}.
 */
final class RedisPresenceBus implements PresenceBus
{
    private ?Redis $redis = null;

    public function __construct(
        private readonly string $redisUrl,
    ) {
    }

    public function publish(string $tenantId, array $payload): void
    {
        if ($tenantId === '') {
            throw new RuntimeException('Presence publish requires tenant_id');
        }
        $payload['tenant_id'] = $tenantId;
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $r = $this->client();
        $ext = (string) ($payload['extension_id'] ?? '');
        if ($ext !== '') {
            $r->set($this->key($tenantId, $ext), $json);
        }
        $r->publish($this->channel($tenantId), $json);
    }

    public function fanout(string $tenantId, array $payload): void
    {
        if ($tenantId === '') {
            throw new RuntimeException('Presence fanout requires tenant_id');
        }
        $payload['tenant_id'] = $tenantId;
        $this->client()->publish($this->channel($tenantId), json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function cache(string $tenantId, string $extensionId, array $snapshot): void
    {
        $snapshot['tenant_id'] = $tenantId;
        $snapshot['extension_id'] = $extensionId;
        $this->client()->set($this->key($tenantId, $extensionId), json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    public function cached(string $tenantId, string $extensionId): ?array
    {
        try {
            $raw = $this->client()->get($this->key($tenantId, $extensionId));
        } catch (RedisException) {
            return null;
        }
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function putTicket(string $ticket, array $payload, int $ttlSeconds = 60): void
    {
        $ttl = max(15, $ttlSeconds);
        $this->client()->setex('captain:portal:ticket:' . $ticket, $ttl, json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function takeTicket(string $ticket): ?array
    {
        $key = 'captain:portal:ticket:' . $ticket;
        $r = $this->client();
        $raw = $r->get($key);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $r->del($key);
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    public static function channelName(string $tenantId): string
    {
        return 'captain:presence:' . $tenantId;
    }

    private function channel(string $tenantId): string
    {
        return self::channelName($tenantId);
    }

    private function key(string $tenantId, string $extensionId): string
    {
        return 'captain:presence:' . $tenantId . ':' . $extensionId;
    }

    private function client(): Redis
    {
        if ($this->redis instanceof Redis) {
            return $this->redis;
        }
        $parts = parse_url($this->redisUrl);
        if ($parts === false) {
            throw new RuntimeException('Invalid REDIS_URL for presence bus');
        }
        $r = new Redis();
        $host = $parts['host'] ?? '127.0.0.1';
        $port = (int) ($parts['port'] ?? 6379);
        if (!$r->connect($host, $port, 1.5)) {
            throw new RuntimeException('Cannot connect to Redis for presence');
        }
        if (isset($parts['pass']) && $parts['pass'] !== '') {
            $r->auth($parts['pass']);
        }
        if (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') {
            $r->select((int) ltrim($parts['path'], '/'));
        }
        $this->redis = $r;

        return $r;
    }
}
