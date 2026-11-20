<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

final class InMemoryCelSource implements CelSource
{
    /** @var list<CelRow> */
    private array $rows = [];

    public function push(CelRow $row): void
    {
        $this->rows[] = $row;
        usort($this->rows, static fn (CelRow $a, CelRow $b): int => $a->id <=> $b->id);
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
        $max = 0;
        foreach ($this->rows as $row) {
            $max = max($max, $row->id);
        }

        return $max;
    }

    public function discardIngestedBefore(int $throughId, string $olderThan): int
    {
        $kept = [];
        $removed = 0;
        foreach ($this->rows as $row) {
            if ($row->id <= $throughId && $row->eventtime < $olderThan) {
                $removed++;
                continue;
            }
            $kept[] = $row;
        }
        $this->rows = $kept;

        return $removed;
    }
}
