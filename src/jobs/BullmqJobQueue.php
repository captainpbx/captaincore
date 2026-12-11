<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

use Redis;
use RuntimeException;

/**
 * Enqueue onto BullMQ queue captaincore-jobs.
 * PHP-FPM cannot run child processes, so this writes the job in Redis itself.
 */
final class BullmqJobQueue implements JobQueue
{
    private const PREFIX = 'bull:captaincore-jobs:';

    private ?Redis $redis = null;

    public function __construct(
        private readonly string $redisUrl,
    ) {
    }

    public function push(array $payload): void
    {
        $runId = (string) ($payload['run_id'] ?? '');
        if ($runId === '') {
            throw new RuntimeException('BullMQ enqueue failed: missing run_id');
        }
        $data = json_encode($payload, JSON_THROW_ON_ERROR);
        $opts = json_encode([
            'jobId' => $runId,
            'removeOnComplete' => ['count' => 200],
            'removeOnFail' => ['count' => 200],
            'attempts' => 0,
        ], JSON_THROW_ON_ERROR);
        $timestamp = (string) (int) floor(microtime(true) * 1000);
        $result = $this->client()->eval(
            self::ADD,
            [self::PREFIX, $runId, 'exec', $data, $opts, $timestamp],
            1,
        );
        if ($result === false) {
            throw new RuntimeException('BullMQ enqueue failed');
        }
    }

    public function redisUrl(): string
    {
        return $this->redisUrl;
    }

    private function client(): Redis
    {
        if ($this->redis instanceof Redis) {
            return $this->redis;
        }
        $parts = parse_url($this->redisUrl);
        if ($parts === false || !isset($parts['host'])) {
            throw new RuntimeException('Invalid REDIS_URL');
        }
        $redis = new Redis();
        if (!$redis->connect($parts['host'], (int) ($parts['port'] ?? 6379), 2.0)) {
            throw new RuntimeException('Cannot connect to Redis');
        }
        if (isset($parts['pass']) && $parts['pass'] !== '') {
            $redis->auth(rawurldecode((string) $parts['pass']));
        }
        $db = isset($parts['path']) ? (int) ltrim((string) $parts['path'], '/') : 0;
        if ($db > 0) {
            $redis->select($db);
        }
        $this->redis = $redis;

        return $redis;
    }

    private const ADD = <<<'LUA'
local prefix = KEYS[1]
local jobId = ARGV[1]
local name = ARGV[2]
local data = ARGV[3]
local opts = ARGV[4]
local timestamp = ARGV[5]
local jobKey = prefix .. jobId
if redis.call('EXISTS', jobKey) == 1 then
  return jobId
end
redis.call('INCR', prefix .. 'id')
redis.call('HSET', jobKey, 'name', name, 'data', data, 'opts', opts, 'timestamp', timestamp, 'delay', 0, 'priority', 0)
local maxEvents = redis.call('HGET', prefix .. 'meta', 'opts.maxLenEvents')
if not maxEvents then
  maxEvents = 10000
  redis.call('HSET', prefix .. 'meta', 'opts.maxLenEvents', maxEvents)
end
redis.call('XADD', prefix .. 'events', '*', 'event', 'added', 'jobId', jobId, 'name', name)
local paused = redis.call('HGET', prefix .. 'meta', 'paused')
if paused then
  redis.call('RPUSH', prefix .. 'paused', jobId)
else
  redis.call('LPUSH', prefix .. 'wait', jobId)
  redis.call('ZADD', prefix .. 'marker', 0, '0')
end
redis.call('XADD', prefix .. 'events', 'MAXLEN', '~', maxEvents, '*', 'event', 'waiting', 'jobId', jobId)
return jobId
LUA;
}
