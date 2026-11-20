<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Retention;

final class NullRetentionHook implements RetentionHook
{
    /** @var array<string, string> */
    private array $policies = [];

    public function register(string $table, string $keepInterval): void
    {
        $this->policies[$table] = $keepInterval;
    }

    public function policies(): array
    {
        return $this->policies;
    }
}
