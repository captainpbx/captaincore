<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

final class NullRecordingPolicy implements RecordingPolicy
{
    public function snapshot(string $tenantId): RecordingPolicySnapshot
    {
        return new RecordingPolicySnapshot('off', null, false);
    }
}
