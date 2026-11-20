<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

/** In-process AMI bus for PHPUnit (no Redis). */
final class MemoryAmiEventBus implements AmiEventBus
{
    /** @var list<AmiBusEntry> */
    private array $entries = [];

    /** @var list<string> */
    private array $streams = [];

    /** @var array<string, int> group|stream => next index */
    private array $cursors = [];

    private int $seq = 0;

    public function publish(string $event, array $headers, string $ts, string $stream = self::STREAM): string
    {
        ++$this->seq;
        $id = (string) $this->seq;
        $this->entries[] = new AmiBusEntry($id, $event, $ts, $headers);
        $this->streams[] = $stream;

        return $id;
    }

    public function claim(string $group, string $consumer, int $count, int $blockMs = 0, string $stream = self::STREAM): array
    {
        $key = $group . '|' . $stream;
        $cursor = $this->cursors[$key] ?? 0;
        $out = [];
        $n = count($this->entries);
        while ($cursor < $n && count($out) < $count) {
            if (($this->streams[$cursor] ?? self::STREAM) === $stream) {
                $out[] = $this->entries[$cursor];
            }
            ++$cursor;
        }
        $this->cursors[$key] = $cursor;

        return $out;
    }

    public function ack(string $group, string $id, string $stream = self::STREAM): void
    {
        // Memory bus advances on claim; ack is a no-op for tests.
    }

    public function lag(string $group, string $stream = self::STREAM): int
    {
        $key = $group . '|' . $stream;
        $cursor = $this->cursors[$key] ?? 0;
        $left = 0;
        for ($i = $cursor; $i < count($this->entries); ++$i) {
            if (($this->streams[$i] ?? self::STREAM) === $stream) {
                ++$left;
            }
        }

        return $left;
    }

    /** Test helper - same as publish for AMI frame injection. */
    public function push(AmiBusEntry $entry, string $stream = self::STREAM): void
    {
        $this->entries[] = $entry;
        $this->streams[] = $stream;
        $this->seq = max($this->seq, (int) $entry->id);
    }
}
