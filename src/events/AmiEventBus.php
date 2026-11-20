<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

/**
 * Hot AMI event bus (Redis Streams in production).
 * Producer: AmiEventPump. Consumer: EventManager (claim → normalize → ACK).
 */
interface AmiEventBus
{
    public const STREAM = RedisAmiEventBus::STREAM;
    /**
     * @param array<string, string> $headers
     * @return string Entry id (stream id or synthetic)
     */
    public function publish(string $event, array $headers, string $ts, string $stream = self::STREAM): string;

    /**
     * Claim pending/new entries for this consumer group.
     *
     * @return list<AmiBusEntry>
     */
    public function claim(string $group, string $consumer, int $count, int $blockMs = 0, string $stream = self::STREAM): array;

    public function ack(string $group, string $id, string $stream = self::STREAM): void;

    /** Approximate backlog for health (pending + never delivered). */
    public function lag(string $group, string $stream = self::STREAM): int;
}
