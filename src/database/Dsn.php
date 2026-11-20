<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database;

use CaptainPbx\CaptainCore\Database\Exception\DatabaseException;

/**
 * One application DSN. Password is never included in redacted() or status payloads.
 */
final readonly class Dsn
{
    public function __construct(
        public string $driver,
        public string $pdoDsn,
        public ?string $username,
        public ?string $password,
        public string $redacted,
    ) {
    }

    public static function parse(string $url): self
    {
        $url = trim($url);
        if ($url === '') {
            throw new DatabaseException('DATABASE_URL is empty');
        }

        if (str_starts_with($url, 'sqlite:') || str_starts_with($url, 'pdo-sqlite:')) {
            return self::parseSqlite($url);
        }

        if (str_starts_with($url, 'mysql://') || str_starts_with($url, 'mariadb://')) {
            return self::parseMysql($url);
        }

        throw new DatabaseException('Unsupported DATABASE_URL driver (use mysql or sqlite)');
    }

    private static function parseSqlite(string $url): self
    {
        $withoutScheme = preg_replace('#^pdo-sqlite:#', 'sqlite:', $url) ?? $url;
        $path = preg_replace('#^sqlite:#', '', $withoutScheme) ?? '';

        if (
            $path === ':memory:'
            || $path === '//:memory:'
            || $path === '///:memory:'
            || $path === '//memory'
        ) {
            return new self('sqlite', 'sqlite::memory:', null, null, 'sqlite:///:memory:');
        }

        // sqlite:///relative or sqlite:////absolute (parse_url breaks on 4 slashes)
        $path = preg_replace('#^//+#', '/', $path) ?? $path;
        if ($path === '' || $path === '/') {
            throw new DatabaseException('SQLite DATABASE_URL is missing a path');
        }

        return new self('sqlite', 'sqlite:' . $path, null, null, 'sqlite://' . $path);
    }

    private static function parseMysql(string $url): self
    {
        $parsed = parse_url($url);
        if ($parsed === false) {
            throw new DatabaseException('Invalid MySQL DATABASE_URL');
        }
        $user = isset($parsed['user']) ? rawurldecode($parsed['user']) : null;
        $pass = isset($parsed['pass']) ? rawurldecode($parsed['pass']) : null;
        $host = $parsed['host'] ?? '127.0.0.1';
        $port = $parsed['port'] ?? 3306;
        $db = ltrim($parsed['path'] ?? '', '/');
        if ($db === '') {
            throw new DatabaseException('MySQL DATABASE_URL is missing a database name');
        }
        $query = [];
        parse_str($parsed['query'] ?? '', $query);
        $charset = is_string($query['charset'] ?? null) ? $query['charset'] : 'utf8mb4';
        $pdoParts = [
            'mysql:host=' . $host,
            'port=' . $port,
            'dbname=' . $db,
            'charset=' . $charset,
        ];
        if (isset($query['unix_socket']) && is_string($query['unix_socket']) && $query['unix_socket'] !== '') {
            $pdoParts[] = 'unix_socket=' . $query['unix_socket'];
        }
        $userLabel = $user ?? '';

        return new self(
            'mysql',
            implode(';', $pdoParts),
            $user,
            $pass,
            sprintf('mysql://%s:***@%s:%d/%s?charset=%s', $userLabel, $host, $port, $db, $charset),
        );
    }
}
