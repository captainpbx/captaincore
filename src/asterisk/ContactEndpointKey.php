<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/**
 * Resolve the PJSIP endpoint/AOR id from AMI ContactList fields.
 * ObjectName is the contact id (often "endpoint;@hash") - never prefer it over Endpoint/AOR.
 */
final class ContactEndpointKey
{
    public static function resolve(
        string $endpointName = '',
        string $endpoint = '',
        string $aor = '',
        string $objectName = '',
    ): string {
        foreach ([$endpointName, $endpoint, $aor] as $cand) {
            $cand = trim($cand);
            if ($cand !== '') {
                return $cand;
            }
        }

        return self::fromObjectName($objectName);
    }

    public static function fromObjectName(string $objectName): string
    {
        $objectName = trim($objectName);
        if ($objectName === '') {
            return '';
        }
        // CLI-style "aor/sip:…"
        $slash = strpos($objectName, '/');
        if ($slash !== false) {
            $objectName = substr($objectName, 0, $slash);
        }
        // Contact id "aor;@hash"
        $semi = strpos($objectName, ';');
        if ($semi !== false) {
            $objectName = substr($objectName, 0, $semi);
        }

        return $objectName;
    }
}
