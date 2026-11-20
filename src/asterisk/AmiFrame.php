<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/** One AMI packet (action response or event). */
final readonly class AmiFrame
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public array $headers,
    ) {
    }

    public function type(): string
    {
        if (isset($this->headers['Event'])) {
            return 'event';
        }
        if (isset($this->headers['Response'])) {
            return 'response';
        }

        return 'unknown';
    }

    public function eventName(): string
    {
        return (string) ($this->headers['Event'] ?? '');
    }

    public function get(string $key): string
    {
        if (isset($this->headers[$key])) {
            return (string) $this->headers[$key];
        }
        $want = strtolower($key);
        if (isset($this->headers[$want])) {
            return (string) $this->headers[$want];
        }
        foreach ($this->headers as $k => $v) {
            if (strtolower((string) $k) === $want) {
                return (string) $v;
            }
        }

        return '';
    }
}
