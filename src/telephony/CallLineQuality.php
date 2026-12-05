<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/** Phone line quality of calls, as measured by the phone system. */
interface CallLineQuality
{
    /**
     * Calls without a measurement are left out.
     *
     * @param list<string> $linkedids
     * @return array<string, array{mos_x100: int, jitter_ms: int, lost_x100: int, rtt_ms: int}> by linkedid
     */
    public function lineQuality(TenantContext $context, array $linkedids): array;
}
