<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

/** Publishes fixed presence state into Asterisk Custom DeviceState (tenant-prefixed). */
interface PresenceTelephony
{
    public function publishDeviceState(string $tenantSlug, string $extensionNumber, string $state): void;
}
