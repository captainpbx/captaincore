<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

use RuntimeException;

/**
 * Low-level AMI TCP transport. One connection; not safe for concurrent use.
 */
final class AmiSocket
{
    /** @var resource|null */
    private $stream = null;

    private string $buffer = '';

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly float $connectTimeout = 3.0,
    ) {
    }

    public function connected(): bool
    {
        return is_resource($this->stream);
    }

    public function connect(): void
    {
        $this->close();
        $errno = 0;
        $errstr = '';
        $stream = @stream_socket_client(
            'tcp://' . $this->host . ':' . $this->port,
            $errno,
            $errstr,
            $this->connectTimeout,
            STREAM_CLIENT_CONNECT,
        );
        if ($stream === false) {
            throw new RuntimeException(sprintf('AMI connect failed: %s (%d)', $errstr, $errno));
        }
        stream_set_blocking($stream, true);
        stream_set_timeout($stream, 5);
        $this->stream = $stream;
        $this->buffer = '';
        $this->skipBanner(2.0);
    }

    /** "Asterisk Call Manager/…" is one line without a blank line after it, so it is not a frame. */
    private function skipBanner(float $timeoutSeconds): void
    {
        $deadline = microtime(true) + $timeoutSeconds;
        while (($end = strpos($this->buffer, "\r\n")) === false) {
            $left = $deadline - microtime(true);
            $read = [$this->stream];
            $write = $except = null;
            if ($left <= 0 || !@stream_select($read, $write, $except, (int) $left, (int) (($left - (int) $left) * 1_000_000))) {
                return;
            }
            $chunk = fread($this->stream, 8192);
            if ($chunk === false || $chunk === '') {
                $this->close();
                throw new RuntimeException('AMI connection closed');
            }
            $this->buffer .= $chunk;
        }
        $this->buffer = substr($this->buffer, $end + 2);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function send(array $headers): void
    {
        $this->assertConnected();
        $out = '';
        foreach ($headers as $k => $v) {
            // A list value repeats the header (Originate takes one Variable line per variable).
            foreach (is_array($v) ? $v : [$v] as $one) {
                $out .= $k . ': ' . $one . "\r\n";
            }
        }
        $out .= "\r\n";
        $written = fwrite($this->stream, $out);
        if ($written === false) {
            $this->close();
            throw new RuntimeException('AMI write failed');
        }
    }

    public function readFrame(float $timeoutSeconds): ?AmiFrame
    {
        $this->assertConnected();
        $deadline = microtime(true) + max(0.05, $timeoutSeconds);
        while (true) {
            if (preg_match('/^(.*?)\r\n\r\n/s', $this->buffer, $m) === 1) {
                $this->buffer = substr($this->buffer, strlen($m[0]));
                $headers = $this->parseHeaders($m[1]);
                if ($headers === []) {
                    continue;
                }

                return new AmiFrame($headers);
            }
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                return null;
            }
            $read = [$this->stream];
            $write = null;
            $except = null;
            $sec = (int) floor($remaining);
            $usec = (int) (($remaining - $sec) * 1_000_000);
            $n = @stream_select($read, $write, $except, $sec, $usec);
            if ($n === false || $n === 0) {
                return null;
            }
            $chunk = fread($this->stream, 8192);
            if ($chunk === false || $chunk === '') {
                $this->close();
                throw new RuntimeException('AMI connection closed');
            }
            $this->buffer .= $chunk;
            if (strlen($this->buffer) > 2_000_000) {
                $this->close();
                throw new RuntimeException('AMI read buffer overflow');
            }
        }
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            @fclose($this->stream);
        }
        $this->stream = null;
        $this->buffer = '';
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @return array<string, string>
     */
    private function parseHeaders(string $block): array
    {
        $headers = [];
        foreach (preg_split('/\r\n/', $block) ?: [] as $line) {
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = array_pad(explode(':', $line, 2), 2, '');
            $headers[trim($k)] = trim($v);
        }

        return $headers;
    }

    private function assertConnected(): void
    {
        if (!is_resource($this->stream)) {
            throw new RuntimeException('AMI socket not connected');
        }
    }
}
