<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/** Stable id for one PJSIP contact instance (hash → URI → fingerprint). */
final class ContactInstanceKey
{
    /**
     * @param array<string, mixed> $ci
     */
    public static function fromContact(array $ci): string
    {
        $hash = isset($ci['hash']) ? trim((string) $ci['hash']) : '';
        if ($hash !== '') {
            return 'h:' . strtolower($hash);
        }
        $uri = isset($ci['uri']) ? trim((string) $ci['uri']) : '';
        if ($uri !== '') {
            return 'u:' . md5($uri);
        }
        $deviceIp = isset($ci['device_ip']) ? (string) $ci['device_ip'] : '';
        $networkIp = isset($ci['network_ip']) ? (string) $ci['network_ip'] : '';
        $userAgent = isset($ci['user_agent']) ? (string) $ci['user_agent'] : '';

        return 'f:' . md5($deviceIp . '|' . $networkIp . '|' . $userAgent);
    }

    public static function hashFromObjectName(string $objectName): ?string
    {
        if (preg_match('/;@([a-f0-9]+)$/i', trim($objectName), $m) === 1) {
            return strtolower($m[1]);
        }

        return null;
    }
}
