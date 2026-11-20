<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/** Fallback when the asterisk module is not loaded. */
final class EmptyApplianceMediaAddress implements ApplianceMediaAddress
{
    public function ipv4(): string
    {
        return '';
    }
}
