<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

final class NullAmiConnectionConfig implements AmiConnectionConfig
{
    public function host(): string
    {
        return '127.0.0.1';
    }

    public function port(): int
    {
        return 5038;
    }

    public function username(): string
    {
        return 'captain';
    }

    public function secret(): ?string
    {
        return null;
    }

    public function eventsEnabled(): bool
    {
        return false;
    }

    public function isConfigured(): bool
    {
        return false;
    }
}
