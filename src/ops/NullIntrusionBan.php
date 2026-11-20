<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

final class NullIntrusionBan implements IntrusionBan
{
    public function banSource(string $ip, string $jail, int $hours): void
    {
    }

    public function reportFailure(string $ip, string $jail): bool
    {
        return false;
    }
}
