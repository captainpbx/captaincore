<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

/**
 * Sync feature DND (portal toggle / *78) into portal Favorite BLF + Redis presence.
 * Telephony DeviceState alone does not update the portal lamp.
 */
interface PresenceBlfMirror
{
    public function mirrorAfterFeatureChange(
        string $tenantId,
        string $extensionId,
        string $extensionNumber,
        bool $dnd,
    ): void;
}
