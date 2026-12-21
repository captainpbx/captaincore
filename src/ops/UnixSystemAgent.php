<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

use CaptainPbx\CaptainCore\Database\Ulid;

/**
 * JSON request/response over the system-agent Unix socket.
 *
 * Safe under php-fpm disable_functions (no exec). Socket must be inside
 * open_basedir (/run/captainpbx on the appliance).
 */
final class UnixSystemAgent implements SystemAgent
{
    public const DEFAULT_SOCKET = '/run/captainpbx/system-agent.sock';

    public function __construct(
        private readonly string $socketPath = self::DEFAULT_SOCKET,
        private readonly float $timeoutSeconds = 8.0,
    ) {
    }

    public function available(): bool
    {
        return $this->socketPath !== '' && file_exists($this->socketPath);
    }

    public function call(string $verb, array $args = []): SystemAgentResult
    {
        if (!$this->available()) {
            return SystemAgentResult::unavailable('system-agent socket is not available');
        }
        $timeout = self::timeoutFor($verb, $this->timeoutSeconds);
        $payload = array_merge(['id' => Ulid::generate(), 'verb' => $verb], $args);
        $line = json_encode($payload, JSON_THROW_ON_ERROR) . "\n";
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client(
            'unix://' . $this->socketPath,
            $errno,
            $errstr,
            $timeout,
        );
        if ($fp === false) {
            return SystemAgentResult::unavailable(
                sprintf('cannot connect to system-agent (%d %s)', $errno, $errstr),
            );
        }
        stream_set_timeout($fp, (int) max(1, $timeout));
        // Agent may reject + close before/while we write (EPIPE). Never let that
        // Notice escalate into a fatal console error - try to read a leftover reply.
        $written = @fwrite($fp, $line);
        if ($written === false || $written < strlen($line)) {
            $raw = @fgets($fp);
            fclose($fp);
            if (is_string($raw) && $raw !== '') {
                return $this->decodeReply($raw);
            }

            return SystemAgentResult::unavailable('cannot write to system-agent');
        }
        $raw = @fgets($fp);
        $timedOut = !empty(stream_get_meta_data($fp)['timed_out']);
        fclose($fp);
        if (!is_string($raw) || $raw === '') {
            if ($timedOut) {
                return SystemAgentResult::unavailable(
                    sprintf('system-agent timed out after %.0fs (%s)', $timeout, $verb),
                );
            }

            return SystemAgentResult::unavailable('system-agent returned no reply');
        }

        return $this->decodeReply($raw);
    }

    public static function timeoutFor(string $verb, float $default = 8.0): float
    {
        return match (true) {
            $verb === 'threat.refresh' => 90.0,
            $verb === 'media.convert' => 90.0,
            $verb === 'asterisk.custom.check' => 60.0,
            $verb === 'import.ssh.test' => 30.0,
            $verb === 'import.ssh.login' => 30.0,
            $verb === 'import.ssh.pull_files' => 3600.0,
            $verb === 'import.ssh.pull_db' => 3600.0,
            $verb === 'geo.refresh' => 90.0,
            $verb === 'geoip.install' => 600.0,
            $verb === 'module.channel.fetch' => 60.0,
            $verb === 'module.package.download' => 180.0,
            $verb === 'module.package.apply' => 180.0,
            $verb === 'module.package.rollback' => 120.0,
            $verb === 'mail.relay' => 20.0,
            $verb === 'apt.check' => 120.0,
            $verb === 'apt.apply' => 180.0,
            $verb === 'apt.status' => 20.0,
            $verb === 'network.apply' => 45.0,
            $verb === 'voicemail.greeting.publish' => 30.0,
            $verb === 'voicemail.greeting.delete' => 15.0,
            $verb === 'fqdn.refresh' => 45.0,
            $verb === 'firewall.inspect' => 20.0,
            str_starts_with($verb, 'firewall.') => 180.0,
            str_starts_with($verb, 'service.') => 90.0,
            default => $default,
        };
    }

    private function decodeReply(string $raw): SystemAgentResult
    {
        try {
            $decoded = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return SystemAgentResult::unavailable('system-agent returned invalid JSON');
        }
        if (!is_array($decoded)) {
            return SystemAgentResult::unavailable('system-agent returned invalid JSON');
        }

        return SystemAgentResult::fromArray($decoded);
    }
}
