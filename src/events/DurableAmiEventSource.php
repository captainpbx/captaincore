<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

use CaptainPbx\CaptainCore\Database\Connection;

/**
 * Durable AMI event buffer (MariaDB / SQLite). Not an in-memory queue.
 * Rows are discarded after the AMI ingest checkpoint advances.
 */
final class DurableAmiEventSource implements AmiEventSource
{
    public const TABLE = 'ami_event_source';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function append(string $event, array $headers, string $ts): int
    {
        $this->ensureTable();
        $table = $this->connection->quoteIdentifier(self::TABLE);
        $json = json_encode($headers, JSON_THROW_ON_ERROR);
        $this->connection->execute(
            'INSERT INTO ' . $table . ' (event, headers_json, received_at) VALUES (?, ?, ?)',
            [$event, $json, $ts],
        );

        return $this->maxId();
    }

    public function fetchAfter(int $lastId, int $limit): array
    {
        $this->ensureTable();
        $table = $this->connection->quoteIdentifier(self::TABLE);
        $rows = $this->connection->select(
            'SELECT id, event, headers_json, received_at FROM ' . $table
            . ' WHERE id > ? ORDER BY id ASC LIMIT ' . max(1, $limit),
            [$lastId],
        );
        $out = [];
        foreach ($rows as $row) {
            $headers = json_decode((string) $row['headers_json'], true);
            if (!is_array($headers)) {
                $headers = [];
            }
            /** @var array<string, string> $stringHeaders */
            $stringHeaders = [];
            foreach ($headers as $k => $v) {
                $stringHeaders[(string) $k] = is_scalar($v) ? (string) $v : '';
            }
            $out[] = new AmiEventRow(
                (int) $row['id'],
                (string) $row['event'],
                (string) $row['received_at'],
                $stringHeaders,
            );
        }

        return $out;
    }

    public function maxId(): int
    {
        $this->ensureTable();
        $table = $this->connection->quoteIdentifier(self::TABLE);
        $row = $this->connection->selectOne('SELECT MAX(id) AS m FROM ' . $table, []);

        return (int) ($row['m'] ?? 0);
    }

    public function discardIngestedBefore(int $throughId, string $olderThan): int
    {
        $this->ensureTable();
        $table = $this->connection->quoteIdentifier(self::TABLE);
        $this->connection->execute(
            'DELETE FROM ' . $table . ' WHERE id <= ? AND received_at < ?',
            [$throughId, $olderThan],
        );

        return 0;
    }

    private function ensureTable(): void
    {
        if ($this->connection->driver() === 'sqlite') {
            $this->connection->execRaw(
                'CREATE TABLE IF NOT EXISTS ami_event_source (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event TEXT NOT NULL,
                    headers_json TEXT NOT NULL,
                    received_at TEXT NOT NULL
                )',
            );

            return;
        }
        $this->connection->execRaw(
            'CREATE TABLE IF NOT EXISTS `ami_event_source` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `event` VARCHAR(64) NOT NULL,
                `headers_json` LONGTEXT NOT NULL,
                `received_at` DATETIME(6) NOT NULL,
                PRIMARY KEY (`id`),
                KEY `ami_event_source_received` (`received_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        );
    }
}
