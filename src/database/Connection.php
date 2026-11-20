<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database;

use CaptainPbx\CaptainCore\Database\Exception\DatabaseException;
use CaptainPbx\CaptainCore\Database\Exception\UnconfiguredConnectionException;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Single MariaDB (or test SQLite) connection. Modules never open their own PDO.
 */
final class Connection
{
    private int $transactionLevel = 0;

    private function __construct(
        private readonly ?PDO $pdo,
        private readonly string $driver,
        private readonly bool $configured,
        private readonly string $redactedDsn,
        private readonly QueryLogger $queryLogger,
    ) {
        if ($this->pdo !== null && $this->driver === 'sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys = ON');
        }
    }

    public static function unconfigured(?QueryLogger $logger = null): self
    {
        return new self(null, 'none', false, '', $logger ?? new QueryLogger(false));
    }

    public static function fromUrl(string $url, ?QueryLogger $logger = null): self
    {
        $logger ??= new QueryLogger(false);
        if (trim($url) === '') {
            return self::unconfigured($logger);
        }

        $dsn = Dsn::parse($url);
        try {
            $pdo = new PDO($dsn->pdoDsn, $dsn->username, $dsn->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new DatabaseException('Database connection failed', 0, $e);
        }

        return new self($pdo, $dsn->driver, true, $dsn->redacted, $logger);
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function redactedDsn(): string
    {
        return $this->redactedDsn;
    }

    public function ping(): bool
    {
        if ($this->pdo === null) {
            return false;
        }
        try {
            $this->pdo->query('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function pdo(): PDO
    {
        return $this->requirePdo();
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     */
    public function execute(string $sql, array $params = []): PDOStatement
    {
        $pdo = $this->requirePdo();
        if ($this->queryLogger->isEnabled()) {
            $this->queryLogger->log($sql, $params);
        }
        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
        } catch (PDOException $e) {
            throw new DatabaseException('Query failed: ' . $e->getMessage(), 0, $e);
        }

        return $statement;
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $params = []): array
    {
        return $this->execute($sql, $params)->fetchAll();
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $params = []): ?array
    {
        $row = $this->execute($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    public function execRaw(string $sql): void
    {
        $pdo = $this->requirePdo();
        if ($this->queryLogger->isEnabled()) {
            $this->queryLogger->log($sql, []);
        }
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            throw new DatabaseException('DDL failed', 0, $e);
        }
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function transactional(callable $fn): mixed
    {
        $this->begin();
        try {
            $result = $fn();
            $this->commit();

            return $result;
        } catch (Throwable $e) {
            if ($this->transactionLevel > 0) {
                $this->rollBack();
            }
            throw $e;
        }
    }

    public function begin(): void
    {
        $pdo = $this->requirePdo();
        if ($this->transactionLevel === 0) {
            $pdo->beginTransaction();
        } else {
            $pdo->exec('SAVEPOINT captain_sp_' . $this->transactionLevel);
        }
        $this->transactionLevel++;
    }

    public function commit(): void
    {
        $pdo = $this->requirePdo();
        if ($this->transactionLevel <= 0) {
            throw new DatabaseException('No transaction to commit');
        }
        if ($this->transactionLevel === 1) {
            // MariaDB auto-commits DDL (CREATE TABLE, etc.), which ends the PDO
            // transaction while we still think a transaction is open.
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            $this->transactionLevel = 0;

            return;
        }
        $this->transactionLevel--;
        $pdo->exec('RELEASE SAVEPOINT captain_sp_' . $this->transactionLevel);
    }

    public function rollBack(): void
    {
        $pdo = $this->requirePdo();
        if ($this->transactionLevel <= 0) {
            throw new DatabaseException('No transaction to roll back');
        }
        if ($this->transactionLevel === 1) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->transactionLevel = 0;

            return;
        }
        $this->transactionLevel--;
        $pdo->exec('ROLLBACK TO SAVEPOINT captain_sp_' . $this->transactionLevel);
    }

    public function inTransaction(): bool
    {
        return $this->transactionLevel > 0;
    }

    public function quoteIdentifier(string $name): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            throw new DatabaseException('Invalid SQL identifier');
        }

        return $this->driver === 'mysql' ? '`' . $name . '`' : '"' . $name . '"';
    }

    public function queryLogger(): QueryLogger
    {
        return $this->queryLogger;
    }

    private function requirePdo(): PDO
    {
        if ($this->pdo === null) {
            throw UnconfiguredConnectionException::missingDsn();
        }

        return $this->pdo;
    }
}
