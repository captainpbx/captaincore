<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * The signed-in account's own preferences. Implemented by Auth.
 */
interface AccountPreferences
{
    /**
     * Merge the given keys into the signed-in account's preferences.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function save(array $payload): array;
}
