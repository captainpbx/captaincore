<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Reachable appliance IPv4 for RTP / ICE SDP (WebRTC and NAT).
 * Implemented by the asterisk module (Global SIP + boot media_address hint).
 */
interface ApplianceMediaAddress
{
    /** IPv4 string, or empty when unknown. */
    public function ipv4(): string;
}
