<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Appliance RTP UDP port range (Asterisk rtpstart/rtpend).
 * Implemented by the asterisk module (Global SIP). Captain Shield opens this range always.
 */
interface RtpMediaPorts
{
    /** @return array{start: int, end: int} */
    public function range(): array;

    /** e.g. udp/10000-20000 for firewall status copy */
    public function firewallLabel(): string;
}
