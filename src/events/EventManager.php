<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

use CaptainPbx\CaptainCore\Database\Clock;
use CaptainPbx\CaptainCore\Events\AmiEventLane;
use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\Retention\RetentionPurger;
use CaptainPbx\CaptainCore\Database\Ulid;

/**
 * Drains the AMI Redis bus (CEL + MessageWaiting + future types) into DomainEvent consumers.
 * Optional CelSource remains for legacy/test injection only.
 */
final class EventManager
{
    public const CHECKPOINT_SOURCE_CEL = 'cel';
    public const CHECKPOINT_SOURCE = self::CHECKPOINT_SOURCE_CEL;
    public const CHECKPOINT_TABLE = 'cel_ingest_checkpoint';
    public const BUS_GROUP = 'captain-events';
    public const BUS_CONSUMER = 'events-1';

    public function __construct(
        private readonly CelSource $source,
        private readonly CelNormalizer $normalizer,
        private readonly AmiEventBus $amiBus,
        private readonly AmiEventNormalizer $amiNormalizer,
        private readonly DomainEventPublisher $publisher,
        private readonly Connection $connection,
        private readonly Clock $clock,
        private readonly RetentionPurger $retention,
        private readonly int $batchSize = 100,
    ) {
    }

    /**
     * @return array{processed: int, last_id: int, lag: int, ami_processed: int, ami_lag: int, purged: array<string, int>}
     */
    public function runOnce(): array
    {
        $this->ensureCheckpointTable();
        // Queue facts first - ringall storms must not wait behind CEL. Drain twice when lagging.
        $queue = $this->drainAmiBus(AmiEventLane::STREAM_QUEUE, false);
        if ($this->amiBus->lag(self::BUS_GROUP, AmiEventLane::STREAM_QUEUE) > 0) {
            $more = $this->drainAmiBus(AmiEventLane::STREAM_QUEUE, false);
            $queue = [
                'processed' => $queue['processed'] + $more['processed'],
                'cel_processed' => $queue['cel_processed'] + $more['cel_processed'],
                'lag' => $more['lag'],
            ];
        }
        $bus = $this->drainAmiBus(AmiEventBus::STREAM, true);
        $cel = $this->drainLegacyCel();

        return [
            'processed' => $cel['processed'] + $bus['cel_processed'],
            'last_id' => $cel['last_id'],
            'lag' => $cel['lag'] + $bus['lag'],
            'ami_processed' => $bus['processed'] + $queue['processed'],
            'ami_lag' => $bus['lag'] + $queue['lag'],
            'purged' => $cel['purged'],
        ];
    }

    public function lag(): int
    {
        $this->ensureCheckpointTable();

        return max(0, $this->source->maxId() - $this->lastIngestedId(self::CHECKPOINT_SOURCE_CEL))
            + max(0, $this->amiBus->lag(self::BUS_GROUP))
            + max(0, $this->amiBus->lag(self::BUS_GROUP, AmiEventLane::STREAM_QUEUE));
    }

    /**
     * @return array{processed: int, cel_processed: int, lag: int}
     */
    private function drainAmiBus(string $stream = AmiEventBus::STREAM, bool $runRetention = true): array
    {
        $entries = $this->amiBus->claim(self::BUS_GROUP, self::BUS_CONSUMER, $this->batchSize, 0, $stream);
        $processed = 0;
        $celProcessed = 0;
        $tenantIds = [];
        foreach ($entries as $entry) {
            try {
                $event = $this->normalizeBusEntry($entry);
                if ($event !== null) {
                    $this->publisher->publish($event);
                    $tenantIds[] = $event->tenantId;
                    if (str_starts_with($event->type, 'call.')) {
                        ++$celProcessed;
                    }
                }
                // ACK only after successful normalize+publish so crash/retry cannot drop work.
                $this->amiBus->ack(self::BUS_GROUP, $entry->id, $stream);
                ++$processed;
            } catch (\Throwable $e) {
                // Leave unacked - XAUTOCLAIM will retry. Continue so one poison frame
                // cannot freeze the rest of the batch or starve the AMI pump loop.
                error_log(sprintf(
                    'events: %s %s not processed: %s at %s:%d',
                    $entry->event,
                    $entry->id,
                    $e->getMessage(),
                    basename($e->getFile()),
                    $e->getLine(),
                ));
            }
        }
        if ($runRetention && $tenantIds !== []) {
            $this->retention->afterIngest($tenantIds, 0);
        }

        return [
            'processed' => $processed,
            'cel_processed' => $celProcessed,
            'lag' => $this->amiBus->lag(self::BUS_GROUP, $stream),
        ];
    }

    private function normalizeBusEntry(AmiBusEntry $entry): ?DomainEvent
    {
        $name = strtolower($entry->event);
        if ($name === 'cel') {
            return $this->normalizer->normalize($this->celRowFromAmi($entry));
        }

        return $this->amiNormalizer->normalize(new AmiEventRow(
            (int) sprintf('%u', crc32($entry->id)),
            $entry->event,
            $entry->ts,
            $entry->headers,
        ));
    }

    private function celRowFromAmi(AmiBusEntry $entry): CelRow
    {
        $h = $entry->headers;
        $get = static function (array $h, string ...$keys) : string {
            foreach ($keys as $k) {
                if (isset($h[$k]) && $h[$k] !== '') {
                    return (string) $h[$k];
                }
                foreach ($h as $hk => $hv) {
                    if (strcasecmp((string) $hk, $k) === 0 && $hv !== '') {
                        return (string) $hv;
                    }
                }
            }

            return '';
        };

        return new CelRow(
            id: 0,
            eventType: $get($h, 'EventName', 'eventname'),
            uniqueid: $get($h, 'UniqueID', 'Uniqueid', 'uniqueid'),
            linkedid: $get($h, 'LinkedID', 'Linkedid', 'linkedid'),
            cidNum: $get($h, 'CallerIDnum', 'CallerIDNum', 'cid_num'),
            exten: $get($h, 'Exten', 'exten'),
            channame: $get($h, 'Channel', 'ChanName', 'channame'),
            accountcode: $get($h, 'AccountCode', 'accountcode'),
            eventtime: $get($h, 'EventTime', 'eventtime') ?: $entry->ts,
            raw: $h,
        );
    }

    /**
     * @return array{processed: int, last_id: int, lag: int, purged: array<string, int>}
     */
    private function drainLegacyCel(): array
    {
        $last = $this->lastIngestedId(self::CHECKPOINT_SOURCE_CEL);
        $batch = $this->source->fetchAfter($last, $this->batchSize);
        $processed = 0;
        $maxSeen = $last;
        $tenantIds = [];
        foreach ($batch as $row) {
            $event = $this->normalizer->normalize($row);
            if ($event !== null) {
                $this->publisher->publish($event);
                $tenantIds[] = $event->tenantId;
            }
            $maxSeen = max($maxSeen, $row->id);
            $processed++;
        }
        if ($maxSeen > $last) {
            $this->advance(self::CHECKPOINT_SOURCE_CEL, $maxSeen, $this->source->maxId());
        }
        $purged = $this->retention->afterIngest($tenantIds, $maxSeen);

        return [
            'processed' => $processed,
            'last_id' => $maxSeen,
            'lag' => max(0, $this->source->maxId() - $maxSeen),
            'purged' => $purged,
        ];
    }

    private function lastIngestedId(string $source): int
    {
        $table = $this->connection->quoteIdentifier(self::CHECKPOINT_TABLE);
        $row = $this->connection->selectOne(
            'SELECT last_ingested_id FROM ' . $table . ' WHERE source = ?',
            [$source],
        );

        return (int) ($row['last_ingested_id'] ?? 0);
    }

    private function advance(string $source, int $id, int $maxId): void
    {
        $table = $this->connection->quoteIdentifier(self::CHECKPOINT_TABLE);
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        $existing = $this->connection->selectOne(
            'SELECT id FROM ' . $table . ' WHERE source = ?',
            [$source],
        );
        $lag = max(0, $maxId - $id);
        if ($existing === null) {
            $this->connection->execute(
                'INSERT INTO ' . $table . ' (id, source, last_ingested_id, lag_seconds, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
                [Ulid::generate(), $source, $id, $lag, $now, $now],
            );

            return;
        }
        $this->connection->execute(
            'UPDATE ' . $table . ' SET last_ingested_id = ?, lag_seconds = ?, updated_at = ? WHERE source = ?',
            [$id, $lag, $now, $source],
        );
    }

    private function ensureCheckpointTable(): void
    {
        if ($this->connection->driver() === 'sqlite') {
            $this->connection->execRaw(
                'CREATE TABLE IF NOT EXISTS cel_ingest_checkpoint (
                    id TEXT NOT NULL PRIMARY KEY,
                    source TEXT NOT NULL,
                    last_ingested_id INTEGER NOT NULL,
                    lag_seconds INTEGER NOT NULL,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )',
            );

            return;
        }
        $this->connection->execRaw(
            'CREATE TABLE IF NOT EXISTS `cel_ingest_checkpoint` (
                `id` CHAR(26) NOT NULL,
                `source` VARCHAR(64) NOT NULL,
                `last_ingested_id` INT NOT NULL,
                `lag_seconds` INT NOT NULL,
                `created_at` DATETIME(6) NOT NULL,
                `updated_at` DATETIME(6) NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        );
    }
}
