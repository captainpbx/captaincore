<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Retention;

/**
 * Register retention windows (documentation / future UI). Deletes run in RetentionPurger.
 */
interface RetentionHook
{
    public function register(string $table, string $keepInterval): void;

    /**
     * @return array<string, string>
     */
    public function policies(): array;
}
