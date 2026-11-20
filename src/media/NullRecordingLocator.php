<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

final class NullRecordingLocator implements RecordingLocator
{
    public function locate(string $tenantId, string $linkedid): ?RecordingRef
    {
        return null;
    }
}
