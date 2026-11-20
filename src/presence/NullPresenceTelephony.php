<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

final class NullPresenceTelephony implements PresenceTelephony
{
    public function publishDeviceState(string $tenantSlug, string $extensionNumber, string $state): void
    {
    }
}
