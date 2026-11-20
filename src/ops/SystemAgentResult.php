<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/** Reply from captain-system-agent (one JSON object). */
final readonly class SystemAgentResult
{
    /**
     * @param array<string, mixed> $data Extra keys from the agent (e.g. network.status).
     */
    public function __construct(
        public bool $ok,
        public string $message,
        public ?string $error = null,
        public array $data = [],
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $ok = ($raw['ok'] ?? false) === true;
        $error = isset($raw['error']) ? (string) $raw['error'] : null;
        $message = (string) ($raw['message'] ?? ($error ?? ''));
        $data = $raw;
        unset($data['ok'], $data['error'], $data['message'], $data['id']);

        return new self($ok, $message, $ok ? null : ($error ?? $message), $data);
    }

    public static function unavailable(string $reason): self
    {
        return new self(false, '', $reason);
    }
}
