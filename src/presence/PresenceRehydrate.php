<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

/** Replay stored presence into Asterisk Custom DeviceState after reload/restart. */
interface PresenceRehydrate
{
    public function rehydrateIntoAsterisk(): void;
}
