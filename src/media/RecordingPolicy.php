<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

interface RecordingPolicy
{
    public function snapshot(string $tenantId): RecordingPolicySnapshot;
}
