<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/** Parse a live PJSIP channel name into the endpoint object id. */
final class PjsipChannelName
{
    public static function endpoint(string $channel): ?string
    {
        $channel = trim($channel);
        if (preg_match('#^PJSIP/([^/ ]+)-([0-9a-fA-F]+)$#', $channel, $m) !== 1) {
            return null;
        }

        return $m[1];
    }
}
