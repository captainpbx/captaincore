<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use RuntimeException;

final class PasswordHasher
{
    public function __construct(
        private readonly int $memoryCost = 65536,
        private readonly int $timeCost = 4,
    ) {
    }

    public function hash(string $plain): string
    {
        $hash = password_hash($plain, PASSWORD_ARGON2ID, $this->options());
        if ($hash === false) {
            throw new RuntimeException('Argon2id hashing failed');
        }

        return $hash;
    }

    public function verify(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, $this->options());
    }

    public function algorithm(): string
    {
        return 'argon2id';
    }

    /**
     * @return array{memory_cost: int, time_cost: int, threads: int}
     */
    private function options(): array
    {
        return [
            'memory_cost' => max(8, $this->memoryCost),
            'time_cost' => max(1, $this->timeCost),
            'threads' => 1,
        ];
    }
}
