<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Read and control allowlisted CaptainPBX systemd units (Captain CLI).
 *
 * Status uses local systemctl (no root). Start/stop/restart prefer the
 * system agent; fall back to sudo -n systemctl when the agent is unavailable
 * (or when restarting the agent itself).
 *
 * Catalog names are captain-*; SystemdUnitResolver maps to the unit file that
 * is actually installed (including a legacy prefix from env, when set).
 */
final class StackServiceControl
{
    private const ACTIONS = ['start', 'stop', 'restart', 'reload'];

    public function __construct(
        private readonly StackServiceCatalog $catalog,
        private readonly ExternalCommandRunner $runner,
        private readonly SystemAgent $agent,
        private readonly SystemdUnitResolver $units = new SystemdUnitResolver(),
    ) {
    }

    /**
     * @return list<array{
     *   id: string,
     *   label: string,
     *   group: string,
     *   unit: string,
     *   load: string,
     *   active: string,
     *   sub: string,
     *   status: string,
     *   pid: string,
     *   memory: string,
     *   uptime: string,
     *   description: string,
     *   ok: bool
     * }>
     */
    public function statusAll(): array
    {
        $out = [];
        foreach ($this->catalog->definitions() as $row) {
            $out[] = $this->statusOne($row);
        }

        return $out;
    }

    /**
     * @param array{id: string, unit: string, label: string, group: string, aliases: list<string>} $row
     * @return array{
     *   id: string,
     *   label: string,
     *   group: string,
     *   unit: string,
     *   load: string,
     *   active: string,
     *   sub: string,
     *   status: string,
     *   pid: string,
     *   memory: string,
     *   uptime: string,
     *   description: string,
     *   ok: bool
     * }
     */
    public function statusOne(array $row): array
    {
        $unit = $this->units->resolve($row['unit']);
        $props = $this->show($unit);
        $active = $props['ActiveState'] ?? 'unknown';
        $sub = $props['SubState'] ?? '';
        $load = $props['LoadState'] ?? '';
        $pid = (string) ($props['MainPID'] ?? '0');
        if ($pid === '0') {
            $pid = '—';
        }
        $ok = in_array($active, ['active', 'activating'], true)
            || (str_ends_with($unit, '.timer') && $active === 'active');

        return [
            'id' => $row['id'],
            'label' => $row['label'],
            'group' => $row['group'],
            'unit' => $unit,
            'load' => $load !== '' ? $load : '—',
            'active' => $active,
            'sub' => $sub !== '' ? $sub : '—',
            'status' => $this->prettyStatus($active, $sub),
            'pid' => $pid,
            'memory' => $this->formatMemory($props['MemoryCurrent'] ?? null),
            'uptime' => $this->formatUptime($props['ActiveEnterTimestamp'] ?? null),
            'description' => trim((string) ($props['Description'] ?? $row['label'])),
            'ok' => $ok,
        ];
    }

    /**
     * @return array{ok: bool, message: string, error: ?string}
     */
    public function act(string $action, string $name): array
    {
        $action = strtolower(trim($action));
        if (!in_array($action, self::ACTIONS, true)) {
            return ['ok' => false, 'message' => '', 'error' => 'unknown action'];
        }
        $row = $this->catalog->resolve($name);
        if ($row === null) {
            return [
                'ok' => false,
                'message' => '',
                'error' => 'unknown service (try: ' . $this->catalog->helpList() . ')',
            ];
        }

        return $this->actUnit($action, $this->units->resolve($row['unit']), $row['id']);
    }

    /**
     * @return list<array{id: string, unit: string, ok: bool, message: string, error: ?string}>
     */
    public function actAll(string $action): array
    {
        $action = strtolower(trim($action));
        $results = [];
        foreach ($this->catalog->forBulk($action) as $row) {
            $unit = $this->units->resolve($row['unit']);
            $one = $this->actUnit($action, $unit, $row['id']);
            $results[] = [
                'id' => $row['id'],
                'unit' => $unit,
                'ok' => $one['ok'],
                'message' => $one['message'],
                'error' => $one['error'],
            ];
        }

        return $results;
    }

    /**
     * @return array{ok: bool, message: string, error: ?string}
     */
    private function actUnit(string $action, string $unit, string $id): array
    {
        // Root already has systemctl; agent rejects uid 0 (SO_PEERCRED).
        // Never drive the agent through its own socket for stop/restart of itself.
        if (!$this->isRoot() && $this->agent->available() && $id !== 'system-agent') {
            $result = $this->agent->call('service.' . $action, ['unit' => $unit]);
            if ($result->ok) {
                $msg = $result->message !== '' ? $result->message : $action . ' ' . $unit;

                return ['ok' => true, 'message' => $msg, 'error' => null];
            }
            $err = (string) ($result->error ?? '');
            // Forbidden / old agents / socket blips → fall back to local systemctl.
            if ($err !== ''
                && $err !== 'unknown verb'
                && $err !== 'forbidden'
                && !str_contains($err, 'not available')
                && !str_contains($err, 'cannot write')
                && !str_contains($err, 'cannot connect')
            ) {
                return ['ok' => false, 'message' => '', 'error' => $err];
            }
        }

        return $this->systemctlLocal($action, $unit);
    }

    /**
     * @return array{ok: bool, message: string, error: ?string}
     */
    private function systemctlLocal(string $action, string $unit): array
    {
        $argv = ['systemctl', $action, $unit];
        if (!$this->isRoot()) {
            $argv = array_merge(['sudo', '-n', '--'], $argv);
        }
        $stdout = [];
        $code = $this->runner->run($argv, false, $stdout);
        if ($code === 0) {
            return ['ok' => true, 'message' => $action . ' ' . $unit, 'error' => null];
        }
        $err = trim(implode("\n", $stdout ?? []));
        if ($err === '') {
            $err = 'systemctl exited ' . $code;
        }
        if (str_contains($err, 'password is required') || str_contains($err, 'a password is required')) {
            $err .= ' — start captain-system-agent, or run: sudo php bin/captain services ' . $action . ' ' . $unit;
        }

        return ['ok' => false, 'message' => '', 'error' => $err];
    }

    /**
     * @return array<string, string>
     */
    private function show(string $unit): array
    {
        $stdout = [];
        $this->runner->run([
            'systemctl',
            'show',
            $unit,
            '-p', 'Id',
            '-p', 'LoadState',
            '-p', 'ActiveState',
            '-p', 'SubState',
            '-p', 'MainPID',
            '-p', 'MemoryCurrent',
            '-p', 'ActiveEnterTimestamp',
            '-p', 'Description',
            '--no-pager',
        ], false, $stdout);
        $props = [];
        foreach ($stdout ?? [] as $line) {
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $props[substr($line, 0, $pos)] = substr($line, $pos + 1);
        }

        return $props;
    }

    private function prettyStatus(string $active, string $sub): string
    {
        return match ($active) {
            'active' => $sub === 'running' || $sub === 'waiting' || $sub === '' ? 'running' : $sub,
            'inactive' => 'stopped',
            'failed' => 'failed',
            'activating' => 'starting',
            'deactivating' => 'stopping',
            default => $active !== '' ? $active : 'unknown',
        };
    }

    private function formatMemory(mixed $raw): string
    {
        if ($raw === null || $raw === '' || $raw === '[not set]' || $raw === '18446744073709551615') {
            return '—';
        }
        if (!is_numeric($raw)) {
            return '—';
        }
        $bytes = (float) $raw;
        if ($bytes <= 0) {
            return '—';
        }
        $units = ['B', 'K', 'M', 'G'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return ($i === 0 ? (string) (int) $bytes : number_format($bytes, $bytes >= 10 ? 0 : 1)) . $units[$i];
    }

    private function formatUptime(mixed $raw): string
    {
        if (!is_string($raw) || $raw === '' || $raw === 'n/a' || str_starts_with($raw, '0 ')) {
            return '—';
        }
        // systemd: "Wed 2026-09-03 12:01:02 UTC" or "Tue 2026-09-03 12:01:02 IST"
        $ts = strtotime($raw);
        if ($ts === false || $ts <= 0) {
            return '—';
        }
        $seconds = max(0, time() - $ts);
        if ($seconds < 60) {
            return $seconds . 's';
        }
        if ($seconds < 3600) {
            return intdiv($seconds, 60) . 'm';
        }
        if ($seconds < 86400) {
            $h = intdiv($seconds, 3600);
            $m = intdiv($seconds % 3600, 60);

            return $h . 'h' . ($m > 0 ? $m . 'm' : '');
        }
        $d = intdiv($seconds, 86400);
        $h = intdiv($seconds % 86400, 3600);

        return $d . 'd' . ($h > 0 ? $h . 'h' : '');
    }

    private function isRoot(): bool
    {
        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }
}
