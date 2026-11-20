<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/** Resolve a tenant recording by Asterisk linkedid (local file or cloud). */
interface RecordingLocator
{
    public function locate(string $tenantId, string $linkedid): ?RecordingRef;
}
