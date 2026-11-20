<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

final class NullPresenceBlfMirror implements PresenceBlfMirror
{
    public function mirrorAfterFeatureChange(
        string $tenantId,
        string $extensionId,
        string $extensionNumber,
        bool $dnd,
    ): void {
    }
}
