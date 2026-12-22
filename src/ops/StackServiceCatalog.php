<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Allowlisted CaptainPBX appliance systemd units for Captain services commands.
 */
final class StackServiceCatalog
{
    /**
     * @return list<array{id: string, unit: string, label: string, group: string, log_source: string, aliases: list<string>}>
     */
    public function definitions(): array
    {
        return [
            [
                'id' => 'nginx',
                'unit' => 'nginx',
                'label' => 'Nginx',
                'group' => 'web',
                'log_source' => 'web',
                'aliases' => ['web'],
            ],
            [
                'id' => 'php-fpm',
                'unit' => 'php8.4-fpm',
                'label' => 'PHP-FPM',
                'group' => 'web',
                'log_source' => 'web',
                'aliases' => ['php', 'fpm', 'php8.4-fpm'],
            ],
            [
                'id' => 'jobs',
                'unit' => 'captain-jobs',
                'label' => 'Jobs worker',
                'group' => 'app',
                'log_source' => 'jobs',
                'aliases' => ['worker', 'captain-jobs', 'captain-worker'],
            ],
            [
                'id' => 'scheduler',
                'unit' => 'captain-scheduler.timer',
                'label' => 'Job scheduler',
                'group' => 'app',
                'log_source' => 'jobs',
                'aliases' => ['timer', 'captain-scheduler', 'captain-scheduler.timer'],
            ],
            [
                'id' => 'events',
                'unit' => 'captain-events',
                'label' => 'Asterisk events',
                'group' => 'app',
                'log_source' => 'events',
                'aliases' => ['captain-events', 'ami', 'cel'],
            ],
            [
                'id' => 'agent-bridge',
                'unit' => 'captain-agent-bridge',
                'label' => 'Voice agent bridge',
                'group' => 'voice',
                'log_source' => 'voice',
                'aliases' => ['captain-agent-bridge', 'voice-agent'],
            ],
            [
                'id' => 'scripts',
                'unit' => 'captain-scripts',
                'label' => 'AGI scripts',
                'group' => 'voice',
                'log_source' => 'voice',
                'aliases' => ['captain-scripts', 'agi'],
            ],
            [
                'id' => 'system-agent',
                'unit' => 'captain-system-agent',
                'label' => 'System agent',
                'group' => 'app',
                'log_source' => 'agent',
                'aliases' => ['agent', 'captain-system-agent'],
            ],
            [
                'id' => 'asterisk',
                'unit' => 'asterisk',
                'label' => 'Asterisk',
                'group' => 'voice',
                'log_source' => 'voice',
                'aliases' => ['voice', 'pbx'],
            ],
            [
                'id' => 'mariadb',
                'unit' => 'mariadb',
                'label' => 'MariaDB',
                'group' => 'data',
                'log_source' => 'db',
                'aliases' => ['db', 'mysql', 'mariadb'],
            ],
            [
                'id' => 'redis',
                'unit' => 'redis-server',
                'label' => 'Redis',
                'group' => 'data',
                'log_source' => 'redis',
                'aliases' => ['redis-server', 'cache'],
            ],
            [
                'id' => 'postfix',
                'unit' => 'postfix',
                'label' => 'Mail (Postfix)',
                'group' => 'mail',
                'log_source' => 'mail',
                'aliases' => ['mail', 'smtp'],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_map(static fn (array $row): string => $row['id'], $this->definitions());
    }

    /**
     * @return list<string>
     */
    public function units(): array
    {
        return array_map(static fn (array $row): string => $row['unit'], $this->definitions());
    }

    /**
     * Resolve a friendly id, alias, or unit name.
     *
     * @return array{id: string, unit: string, label: string, group: string, log_source: string, aliases: list<string>}|null
     */
    public function resolve(string $name): ?array
    {
        $needle = strtolower(trim($name));
        if ($needle === '') {
            return null;
        }
        foreach ($this->definitions() as $row) {
            if ($row['id'] === $needle || $row['unit'] === $needle) {
                return $row;
            }
            foreach ($row['aliases'] as $alias) {
                if (strtolower($alias) === $needle) {
                    return $row;
                }
            }
        }

        return null;
    }

    /**
     * Units included in --all start/stop/restart (system-agent excluded from bulk stop).
     *
     * @return list<array{id: string, unit: string, label: string, group: string, log_source: string, aliases: list<string>}>
     */
    public function forBulk(string $action): array
    {
        $action = strtolower($action);
        $out = [];
        foreach ($this->definitions() as $row) {
            if ($action === 'stop' && $row['id'] === 'system-agent') {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    public function helpList(): string
    {
        $parts = [];
        foreach ($this->definitions() as $row) {
            $parts[] = $row['id'];
        }

        return implode(', ', $parts);
    }
}
