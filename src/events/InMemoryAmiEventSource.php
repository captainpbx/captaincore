<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

/**
 * Test-only buffer. Production uses DurableAmiEventSource (MariaDB).
 */
final class InMemoryAmiEventSource implements AmiEventSource
{
    /** @var list<AmiEventRow> */
    private array $rows = [];

    private int $seq = 0;

    public function push(AmiEventRow $row): void
    {
        $this->rows[] = $row;
        $this->seq = max($this->seq, $row->id);
        usort($this->rows, static fn (AmiEventRow $a, AmiEventRow $b): int => $a->id <=> $b->id);
    }

    public function append(string $event, array $headers, string $ts): int
    {
        ++$this->seq;
        $this->push(new AmiEventRow($this->seq, $event, $ts, $headers));

        return $this->seq;
    }

    public function fetchAfter(int $lastId, int $limit): array
    {
        $out = [];
        foreach ($this->rows as $row) {
            if ($row->id > $lastId) {
                $out[] = $row;
                if (count($out) >= $limit) {
                    break;
                }
            }
        }

        return $out;
    }

    public function maxId(): int
    {
        return $this->seq;
    }

    public function discardIngestedBefore(int $throughId, string $olderThan): int
    {
        $kept = [];
        $removed = 0;
        foreach ($this->rows as $row) {
            if ($row->id <= $throughId && $row->ts < $olderThan) {
                ++$removed;
                continue;
            }
            $kept[] = $row;
        }
        $this->rows = $kept;

        return $removed;
    }
}
