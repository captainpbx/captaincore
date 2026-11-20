<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

/**
 * Adapts a callable into {@see DataPackProgress}.
 */
final class CallbackDataPackProgress implements DataPackProgress
{
    /** @param callable(string, array<string, mixed>): void $callback */
    public function __construct(
        private readonly mixed $callback,
    ) {
    }

    public function info(string $message, array $context = []): void
    {
        ($this->callback)($message, $context);
    }
}
