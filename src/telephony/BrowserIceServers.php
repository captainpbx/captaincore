<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Browser / softphone ICE servers (STUN/TURN) for WebRTC sessions.
 * Implemented from Global SIP Settings so Asterisk RTP and the browser share one source.
 */
interface BrowserIceServers
{
    /**
     * @return list<array{urls: list<string>|string, username?: string, credential?: string}>
     */
    public function forBrowser(): array;
}
