<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing\Rehearsal;

use CaptainPbx\CaptainCore\Importing\Rehearsal;
use CaptainPbx\CaptainCore\Presence\PresenceTelephony;

final class RehearsalPresenceTelephony implements PresenceTelephony
{
    public function __construct(
        private readonly PresenceTelephony $inner,
        private readonly Rehearsal $rehearsal,
    ) {
    }

    public function publishDeviceState(string $tenantSlug, string $extensionNumber, string $state): void
    {
        if ($this->rehearsal->active()) {
            $this->rehearsal->hold('presence', $state);

            return;
        }
        $this->inner->publishDeviceState($tenantSlug, $extensionNumber, $state);
    }
}
