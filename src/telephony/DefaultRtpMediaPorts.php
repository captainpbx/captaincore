<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/** Fallback when the asterisk module is not loaded. */
final class DefaultRtpMediaPorts implements RtpMediaPorts
{
    public const START = 10000;
    public const END = 20000;

    public function range(): array
    {
        return ['start' => self::START, 'end' => self::END];
    }

    public function firewallLabel(): string
    {
        $r = $this->range();

        return 'udp/' . $r['start'] . '-' . $r['end'];
    }
}
