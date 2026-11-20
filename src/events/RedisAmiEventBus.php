<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

use Redis;
use RedisException;
use RuntimeException;

/**
 * Redis Streams AMI bus - cheap enqueue under load; consumers XACK after DomainEvent fan-out.
 *
 * Queue facts use a larger approx MAXLEN than CDR so ringall AgentCalled storms (100s of
 * agents) are not trimmed before the consumer group catches up. Pending idle entries are
 * XAUTOCLAIM'd so a crashed worker cannot strand events forever.
 */
final class RedisAmiEventBus implements AmiEventBus
{
    public const STREAM = 'captain:ami:events';
    public const DEFAULT_GROUP = 'captain-events';

    /** Idle ms before another consumer may reclaim a pending entry. */
    private const PENDING_IDLE_MS = 30_000;

    private ?Redis $redis = null;

    public function __construct(
        private readonly string $redisUrl,
        private readonly int $maxLen = 200_000,
        private readonly int $queueMaxLen = 1_000_000,
    ) {
    }

    public function publish(string $event, array $headers, string $ts, string $stream = self::STREAM): string
    {
        $r = $this->client();
        $maxLen = $stream === AmiEventLane::STREAM_QUEUE ? $this->queueMaxLen : $this->maxLen;
        $id = $r->xAdd($stream, '*', [
            'event' => $event,
            'ts' => $ts,
            'headers' => json_encode($headers, JSON_THROW_ON_ERROR),
        ], $maxLen, true);
        if ($id === false || $id === '') {
            throw new RuntimeException('Redis XADD failed for AMI event bus');
        }

        return (string) $id;
    }

    public function claim(string $group, string $consumer, int $count, int $blockMs = 0, string $stream = self::STREAM): array
    {
        $r = $this->client();
        $this->ensureGroup($r, $group, $stream);
        $count = max(1, $count);
        $out = [];
        $reclaimed = $this->claimIdlePending($r, $group, $consumer, $stream, max(1, intdiv($count, 2)));
        foreach ($reclaimed as $entry) {
            $out[] = $entry;
            if (count($out) >= $count) {
                return $out;
            }
        }
        $need = $count - count($out);
        try {
            $raw = $r->xReadGroup($group, $consumer, [$stream => '>'], $need, $blockMs > 0 ? $blockMs : null);
        } catch (RedisException $e) {
            throw new RuntimeException('Redis XREADGROUP failed: ' . $e->getMessage(), 0, $e);
        }
        if ($raw === false || $raw === null || $raw === []) {
            return $out;
        }
        $streamRows = $raw[$stream] ?? reset($raw) ?: [];
        foreach ($streamRows as $id => $fields) {
            $entry = $this->entryFromFields((string) $id, $fields);
            if ($entry !== null) {
                $out[] = $entry;
            }
        }

        return $out;
    }

    public function ack(string $group, string $id, string $stream = self::STREAM): void
    {
        $this->client()->xAck($stream, $group, [$id]);
    }

    public function lag(string $group, string $stream = self::STREAM): int
    {
        try {
            $r = $this->client();
            $this->ensureGroup($r, $group, $stream);
            $info = $r->xInfo('GROUPS', $stream);
            if (!is_array($info)) {
                return 0;
            }
            foreach ($info as $row) {
                $map = is_array($row) ? $this->flatToMap($row) : [];
                if (($map['name'] ?? '') === $group) {
                    return (int) ($map['lag'] ?? $map['pending'] ?? 0);
                }
            }
            $len = $r->xLen($stream);

            return is_int($len) ? $len : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Reclaim entries stuck in PEL after a worker crash (claimed but never XACK'd).
     *
     * @return list<AmiBusEntry>
     */
    private function claimIdlePending(Redis $r, string $group, string $consumer, string $stream, int $count): array
    {
        if ($count < 1 || !method_exists($r, 'xAutoClaim')) {
            return [];
        }
        try {
            // phpredis: xAutoClaim(stream, group, consumer, minIdleMs, start, count)
            $raw = $r->xAutoClaim($stream, $group, $consumer, self::PENDING_IDLE_MS, '0-0', $count);
        } catch (\Throwable) {
            return [];
        }
        if (!is_array($raw)) {
            return [];
        }
        // Shape varies: [nextId, [id => fields, …], …] or associative.
        $messages = [];
        if (isset($raw[1]) && is_array($raw[1])) {
            $messages = $raw[1];
        } elseif (isset($raw['messages']) && is_array($raw['messages'])) {
            $messages = $raw['messages'];
        }
        $out = [];
        foreach ($messages as $id => $fields) {
            $entry = $this->entryFromFields((string) $id, $fields);
            if ($entry !== null) {
                $out[] = $entry;
            }
        }

        return $out;
    }

    /** @param mixed $fields */
    private function entryFromFields(string $id, mixed $fields): ?AmiBusEntry
    {
        if (!is_array($fields)) {
            return null;
        }
        $map = $this->flatToMap($fields);
        $headers = json_decode((string) ($map['headers'] ?? '{}'), true);
        if (!is_array($headers)) {
            $headers = [];
        }
        $stringHeaders = [];
        foreach ($headers as $k => $v) {
            $stringHeaders[(string) $k] = is_scalar($v) ? (string) $v : '';
        }

        return new AmiBusEntry(
            $id,
            (string) ($map['event'] ?? ''),
            (string) ($map['ts'] ?? gmdate('Y-m-d H:i:s')),
            $stringHeaders,
        );
    }

    private function ensureGroup(Redis $r, string $group, string $stream = self::STREAM): void
    {
        try {
            $r->xGroup('CREATE', $stream, $group, '0', true);
        } catch (RedisException) {
            // busygroup = already exists
        }
    }

    private function client(): Redis
    {
        if ($this->redis instanceof Redis) {
            return $this->redis;
        }
        $parts = parse_url($this->redisUrl);
        if ($parts === false) {
            throw new RuntimeException('Invalid REDIS_URL');
        }
        $host = $parts['host'] ?? '127.0.0.1';
        $port = (int) ($parts['port'] ?? 6379);
        $db = 0;
        if (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') {
            $db = (int) ltrim($parts['path'], '/');
        }
        $r = new Redis();
        if (!$r->connect($host, $port, 2.0)) {
            throw new RuntimeException('Cannot connect to Redis for AMI event bus');
        }
        if (isset($parts['pass']) && $parts['pass'] !== '') {
            $r->auth(rawurldecode($parts['pass']));
        }
        if ($db > 0) {
            $r->select($db);
        }
        $this->redis = $r;

        return $r;
    }

    /**
     * @param array<int|string, mixed> $fields
     * @return array<string, string>
     */
    private function flatToMap(array $fields): array
    {
        if ($fields !== [] && array_is_list($fields)) {
            $map = [];
            for ($i = 0; $i + 1 < count($fields); $i += 2) {
                $map[(string) $fields[$i]] = (string) $fields[$i + 1];
            }

            return $map;
        }
        $map = [];
        foreach ($fields as $k => $v) {
            $map[(string) $k] = is_scalar($v) ? (string) $v : '';
        }

        return $map;
    }
}
