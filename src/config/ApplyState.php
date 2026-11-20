<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Config;

/**
 * Whether generated Asterisk config is ahead of what was last applied.
 * Modules mark pending; apply() marks applied. PHP never writes /etc/asterisk.
 */
interface ApplyState
{
    public function markPending(): void;

    public function markApplied(): void;

    public function pending(): bool;
}
