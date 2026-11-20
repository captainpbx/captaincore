<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Empty ICE list when Global SIP has no STUN/TURN configured.
 * Operators set servers under Global SIP - nothing is baked in here.
 */
final class DefaultBrowserIceServers implements BrowserIceServers
{
    public function forBrowser(): array
    {
        return [];
    }
}
