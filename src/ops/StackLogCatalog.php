<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Journal units and plaintext files that make up the CaptainPBX appliance stack.
 */
final class StackLogCatalog
{
    public const SOURCE_ALL = 'all';

    /** @var list<string> */
    public const SOURCES = ['all', 'web', 'auth', 'jobs', 'events', 'db', 'voice', 'redis', 'mail', 'agent'];

    public function __construct(
        private readonly SystemdUnitResolver $units = new SystemdUnitResolver(),
    ) {
    }

    /**
     * @return list<string>
     */
    public function units(string $source): array
    {
        $map = [
            'web' => ['nginx', 'php8.4-fpm'],
            'auth' => ['nginx', 'php8.4-fpm'],
            'jobs' => ['captain-jobs', 'captain-scheduler.timer', 'captain-scheduler'],
            'events' => ['captain-events'],
            'db' => ['mariadb'],
            'voice' => ['asterisk', 'captain-agent-bridge', 'captain-scripts'],
            'redis' => ['redis-server'],
            'mail' => ['postfix'],
            'agent' => ['captain-system-agent'],
            'all' => [
                'nginx',
                'php8.4-fpm',
                'captain-jobs',
                'captain-scheduler.timer',
                'captain-events',
                'captain-system-agent',
                'captain-app-init',
                'asterisk',
                'captain-agent-bridge',
                'captain-scripts',
                'mariadb',
                'redis-server',
                'postfix',
            ],
        ];

        return $this->units->resolveMany($map[$this->normalizeSource($source)] ?? $map['all']);
    }

    /**
     * Candidate plaintext logs (may not exist on this host).
     * Paths under /var/log/nginx, /var/log/asterisk, etc. are for System Agent /
     * CLI only - PHP-FPM open_basedir excludes them.
     *
     * @return list<string>
     */
    public function files(string $source): array
    {
        $app = $this->appLogPath();
        $web = [
            '/var/log/nginx/error.log',
            '/var/log/nginx/access.log',
            '/var/log/captainpbx/php-fpm.log',
            $app,
        ];
        $map = [
            'web' => $web,
            'auth' => [
                '/var/log/nginx/access.log',
                '/var/log/nginx/error.log',
                '/var/log/captainpbx/php-fpm.log',
                $app,
            ],
            'jobs' => [$app],
            'events' => [$app],
            'db' => ['/var/log/mysql/error.log', '/var/log/mysql/mariadb.log'],
            'voice' => ['/var/log/asterisk/messages', '/var/log/asterisk/full'],
            'redis' => ['/var/log/redis/redis-server.log'],
            'mail' => ['/var/log/mail.log', '/var/log/mail.err'],
            'agent' => [$app],
            'all' => array_values(array_unique(array_merge(
                $web,
                [
                    '/var/log/asterisk/messages',
                    '/var/log/asterisk/full',
                    '/var/log/captainpbx-setup.log',
                    '/var/log/mail.log',
                ],
            ))),
        ];

        return $map[$this->normalizeSource($source)] ?? $map['all'];
    }

    /**
     * Files PHP-FPM may probe without open_basedir warnings.
     * Prefer System Agent for nginx/Asterisk/MariaDB paths.
     *
     * @return list<string>
     */
    public function readableFiles(string $source): array
    {
        $out = [];
        foreach ($this->files($source) as $path) {
            if (!$this->withinOpenBasedir($path)) {
                continue;
            }
            if (is_readable($path)) {
                $out[] = $path;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $units
     * @param list<string> $files
     * @return list<string>
     */
    public function journalctlArgv(array $units, int $lines, bool $follow, ?string $since): array
    {
        $argv = ['journalctl', '--no-pager', '--no-hostname', '-o', 'short-iso', '-n', (string) max(1, $lines)];
        foreach ($units as $unit) {
            $argv[] = '-u';
            $argv[] = $unit;
        }
        if ($since !== null && $since !== '') {
            $argv[] = '--since';
            $argv[] = $since;
        }
        if ($follow) {
            $argv[] = '-f';
        }

        return $argv;
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    public function tailArgv(array $files, int $lines, bool $follow): array
    {
        $argv = ['tail', '-n', (string) max(1, $lines)];
        if ($follow) {
            $argv[] = '-F';
        }
        foreach ($files as $file) {
            $argv[] = $file;
        }

        return $argv;
    }

    /**
     * One shell that follows journald units and plaintext files together.
     *
     * @param list<string> $units
     * @param list<string> $files
     * @return list<string>
     */
    public function followArgv(array $units, array $files, int $lines, ?string $since): array
    {
        $journal = $this->journalctlArgv($units, $lines, true, $since);
        if ($files === []) {
            return $journal;
        }

        $script = 'set -euo pipefail' . "\n"
            . $this->joinArgv($journal) . ' &' . "\n"
            . 'j=$!' . "\n"
            . $this->joinArgv($this->tailArgv($files, $lines, true)) . ' &' . "\n"
            . 't=$!' . "\n"
            . 'trap \'kill $j $t 2>/dev/null || true\' INT TERM EXIT' . "\n"
            . 'wait';

        return ['bash', '-lc', $script];
    }

    public function normalizeSource(string $source): string
    {
        $source = strtolower(trim($source));

        return in_array($source, self::SOURCES, true) ? $source : self::SOURCE_ALL;
    }

    public function appLogPath(): string
    {
        $env = getenv('CAPTAIN_LOG_PATH');
        if (is_string($env) && $env !== '') {
            return $env;
        }
        $root = getenv('CAPTAINCORE_ROOT');
        if (is_string($root) && $root !== '' && is_dir($root)) {
            return rtrim($root, '/') . '/var/log/captainpbx-app.log';
        }
        if (is_dir('/opt/captainpbx')) {
            return '/opt/captainpbx/var/log/captainpbx-app.log';
        }

        return captain_repo_root() . '/var/log/captainpbx-app.log';
    }

    /**
     * @param list<string> $argv
     */
    private function joinArgv(array $argv): string
    {
        return implode(' ', array_map(static fn (string $part): string => escapeshellarg($part), $argv));
    }

    /**
     * True when open_basedir is off, or $path is under an allowed prefix.
     * Must not call is_readable/realpath on disallowed paths (that emits warnings into php-fpm.log).
     */
    private function withinOpenBasedir(string $path): bool
    {
        $basedir = ini_get('open_basedir');
        if (!is_string($basedir) || $basedir === '') {
            return true;
        }
        $path = str_replace("\0", '', $path);
        if ($path === '' || $path[0] !== '/') {
            return false;
        }
        foreach (explode(PATH_SEPARATOR, $basedir) as $allowed) {
            $allowed = rtrim($allowed, '/');
            if ($allowed === '') {
                continue;
            }
            if ($path === $allowed || str_starts_with($path, $allowed . '/')) {
                return true;
            }
        }

        return false;
    }
}
