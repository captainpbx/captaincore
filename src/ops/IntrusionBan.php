<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Host firewall intrusion ban (fail2ban-class). Implemented by Captain Shield.
 */
interface IntrusionBan
{
    /** Immediate ban (hours clamped by implementer). */
    public function banSource(string $ip, string $jail, int $hours): void;

    /**
     * Record one auth/scan failure. Bans when ids.json threshold is reached
     * inside the configured window. Returns true when a ban was applied.
     */
    public function reportFailure(string $ip, string $jail): bool;
}
