<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Retention;

use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\Exception\DatabaseException;
use Throwable;

/**
 * DELETE reuses pages inside InnoDB; the file on disk does not shrink until
 * OPTIMIZE TABLE (MariaDB, innodb_file_per_table) or VACUUM (SQLite).
 * This is never automatic after a purge.
 */
final class TablespaceReclaimer
{
    /** @var list<string> */
    public const VOLUME_TABLES = [
        'cdr_events',
        'cdr_records',
        'cdr_link_aliases',
        'cdr_report_daily',
        'audit_events',
        'auth_login_events',
    ];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return array{driver: string, shrunk_file: bool, tables: list<array{table: string, ok: bool, message: string}>, note: string}
     */
    public function reclaim(): array
    {
        $driver = $this->connection->driver();
        if ($driver === 'sqlite') {
            try {
                $this->connection->execRaw('VACUUM');

                return [
                    'driver' => $driver,
                    'shrunk_file' => true,
                    'tables' => [['table' => '*', 'ok' => true, 'message' => 'VACUUM']],
                    'note' => 'SQLite VACUUM rebuilt the file. MariaDB needs OPTIMIZE TABLE per table.',
                ];
            } catch (Throwable $e) {
                return [
                    'driver' => $driver,
                    'shrunk_file' => false,
                    'tables' => [['table' => '*', 'ok' => false, 'message' => $e->getMessage()]],
                    'note' => 'VACUUM failed. DELETE already freed rows for reuse inside the file.',
                ];
            }
        }

        $tables = [];
        foreach (self::VOLUME_TABLES as $table) {
            try {
                $this->connection->execute('OPTIMIZE TABLE ' . $this->connection->quoteIdentifier($table));
                $tables[] = ['table' => $table, 'ok' => true, 'message' => 'OPTIMIZE TABLE'];
            } catch (DatabaseException $e) {
                $tables[] = ['table' => $table, 'ok' => false, 'message' => $e->getMessage()];
            }
        }

        return [
            'driver' => $driver,
            'shrunk_file' => true,
            'tables' => $tables,
            'note' => 'InnoDB DELETE does not shrink .ibd files. OPTIMIZE TABLE returns unused space to the OS when innodb_file_per_table=ON. It can lock the table; run in a maintenance window.',
        ];
    }
}
