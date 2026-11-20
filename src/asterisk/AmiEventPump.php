<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

use CaptainPbx\CaptainCore\Events\AmiEventBus;
use CaptainPbx\CaptainCore\Events\AmiEventLane;
use CaptainPbx\CaptainCore\Events\AmiHotFanout;
use CaptainPbx\CaptainCore\Logging\AppLogger;

/**
 * Long-lived AMI connection (Events: on). Enqueues allowlisted frames onto AmiEventBus (Redis Streams).
 * Never buffers unbounded in PHP or MariaDB - Redis is the hot queue.
 */
final class AmiEventPump
{
    private ?AmiSocket $socket = null;

    private float $lastConnectAttempt = 0.0;

    public function __construct(
        private readonly AmiConnectionConfig $config,
        private readonly AmiEventBus $bus,
        private readonly AppLogger $log,
        private readonly AmiHotFanout $hot,
    ) {
    }

    /**
     * @return array{read: int, stored: int, connected: bool, drained: bool}
     */
    public function poll(float $readTimeoutSeconds = 0.2, int $maxFrames = 500): array
    {
        if (!$this->config->eventsEnabled() || !$this->config->isConfigured() || $this->config->secret() === null) {
            return ['read' => 0, 'stored' => 0, 'connected' => false, 'drained' => true];
        }
        if (!$this->ensureConnected()) {
            return ['read' => 0, 'stored' => 0, 'connected' => false, 'drained' => true];
        }

        $read = 0;
        $stored = 0;
        $wallDeadline = microtime(true) + max(0.05, $readTimeoutSeconds);
        $drained = true;
        try {
            while ($read < $maxFrames) {
                $remaining = $wallDeadline - microtime(true);
                $slice = $read === 0 ? max(0.05, $remaining) : 0.02;
                if ($remaining <= 0 && $read > 0) {
                    $drained = false;
                    break;
                }
                if ($remaining <= 0 && $read === 0) {
                    break;
                }
                $frame = $this->socket?->readFrame($slice);
                if ($frame === null) {
                    $drained = true;
                    break;
                }
                if ($frame->type() !== 'event') {
                    continue;
                }
                ++$read;
                $lane = AmiEventLane::of($frame->eventName(), $frame->headers);
                if ($lane === AmiEventLane::DROP) {
                    continue;
                }
                if ($lane === AmiEventLane::HOT) {
                    try {
                        $this->hot->handle($frame->eventName(), $frame->headers);
                    } catch (\Throwable $e) {
                        $this->log->warning('Asterisk', 'ami.hot', $e->getMessage());
                    }
                    continue;
                }
                $this->bus->publish(
                    $frame->eventName(),
                    $frame->headers,
                    gmdate('Y-m-d H:i:s.u'),
                    AmiEventLane::stream($lane),
                );
                ++$stored;
            }
            if ($read >= $maxFrames) {
                $drained = false;
            }
        } catch (\Throwable $e) {
            $this->log->warning('Asterisk', 'ami.pump', 'AMI pump disconnected: ' . $e->getMessage());
            $this->disconnect();
            $drained = true;
        }

        return [
            'read' => $read,
            'stored' => $stored,
            'connected' => $this->socket !== null,
            'drained' => $drained,
        ];
    }

    public function disconnect(): void
    {
        $this->socket?->close();
        $this->socket = null;
    }

    private function ensureConnected(): bool
    {
        if ($this->socket !== null && $this->socket->connected()) {
            return true;
        }
        $now = microtime(true);
        if (($now - $this->lastConnectAttempt) < 2.0) {
            return false;
        }
        $this->lastConnectAttempt = $now;
        $secret = $this->config->secret();
        if ($secret === null) {
            return false;
        }
        try {
            $socket = new AmiSocket($this->config->host(), $this->config->port());
            $socket->connect();
            $socket->send([
                'Action' => 'Login',
                'Username' => $this->config->username(),
                'Secret' => $secret,
                'Events' => 'on',
            ]);
            $deadline = microtime(true) + 3.0;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if (strcasecmp($frame->get('Response'), 'Success') === 0) {
                    $this->socket = $socket;
                    $this->log->info('Asterisk', 'ami.pump', 'AMI event connection up (Redis bus)');

                    return true;
                }
                if (strcasecmp($frame->get('Response'), 'Error') === 0) {
                    $socket->close();
                    $this->log->warning('Asterisk', 'ami.pump', 'AMI login failed: ' . $frame->get('Message'));

                    return false;
                }
            }
            $socket->close();
        } catch (\Throwable $e) {
            $this->log->warning('Asterisk', 'ami.pump', 'AMI connect failed: ' . $e->getMessage());
        }

        return false;
    }
}
