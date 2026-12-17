<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/** Tells whether a caller reached somebody after a moment in the call. */
interface CallConnections
{
    /**
     * Calls nothing is known about yet are left out.
     *
     * @param array<string, string> $since UTC time by linkedid
     * @return array<string, array{state: 'answered'|'voicemail'|'ended', at: string}> by linkedid; ended means the call is over and nobody took it
     */
    public function connectedAfter(TenantContext $context, array $since): array;
}
