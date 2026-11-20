<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

use CaptainPbx\CaptainCore\Net\IpHost;

/**
 * Contact URI host for Endpoint Watch: rewritten (often public NAT) host first,
 * not x-ast-orig-host (MicroSIP and similar still put the phone LAN there).
 */
final class ContactHost
{
    /**
     * IP column value. Keeps IPv4 host:port when the URI has a port.
     */
    public static function deviceDisplay(string $uri): ?string
    {
        $picked = self::pick($uri);
        if ($picked === null) {
            return null;
        }
        $ip = $picked['ip'];
        $port = $picked['port'];
        if ($port === null) {
            return $ip;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return '[' . $ip . ']:' . $port;
        }

        return $ip . ':' . $port;
    }

    public static function deviceIp(string $uri): ?string
    {
        $picked = self::pick($uri);

        return $picked['ip'] ?? null;
    }

    /**
     * @return array{ip: string, port: ?int}|null
     */
    private static function pick(string $uri): ?array
    {
        $uriHost = self::hostPortFromSip($uri);
        $origHost = self::hostPortFromOrig($uri);
        $uriPublic = $uriHost !== null && IpHost::isPublic($uriHost['ip']);
        $origPublic = $origHost !== null && IpHost::isPublic($origHost['ip']);
        if ($uriPublic) {
            return $uriHost;
        }
        if ($origPublic) {
            return $origHost;
        }

        return $uriHost ?? $origHost;
    }

    /**
     * @return array{ip: string, port: ?int}|null
     */
    private static function hostPortFromSip(string $uri): ?array
    {
        $raw = null;
        if (preg_match('/@(\[[0-9a-fA-F:]+\](?::\d{1,5})?|(?:\d{1,3}\.){3}\d{1,3}(?::\d{1,5})?)/', $uri, $m) === 1) {
            $raw = $m[1];
        } elseif (preg_match('#sip[s]?:(\[[0-9a-fA-F:]+\](?::\d{1,5})?|(?:\d{1,3}\.){3}\d{1,3}(?::\d{1,5})?)#i', $uri, $m) === 1) {
            $raw = $m[1];
        }

        return self::splitHostPort($raw);
    }

    /**
     * @return array{ip: string, port: ?int}|null
     */
    private static function hostPortFromOrig(string $uri): ?array
    {
        if (preg_match('/x-ast-orig-host=([^;>\s]+)/i', $uri, $m) !== 1) {
            return null;
        }

        return self::splitHostPort($m[1]);
    }

    /**
     * @return array{ip: string, port: ?int}|null
     */
    private static function splitHostPort(?string $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $port = null;
        if (preg_match('/^\[([0-9a-fA-F:]+)\]:(\d{1,5})$/', $raw, $m) === 1) {
            $ip = $m[1];
            $port = (int) $m[2];
        } elseif (preg_match('/^\[([0-9a-fA-F:]+)\]$/', $raw, $m) === 1) {
            $ip = $m[1];
        } elseif (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):(\d{1,5})$/', $raw, $m) === 1) {
            $ip = $m[1];
            $port = (int) $m[2];
        } else {
            $ip = $raw;
        }
        $ip = IpHost::normalize($ip);
        if ($ip === null) {
            return null;
        }
        if ($port !== null && ($port < 1 || $port > 65535)) {
            $port = null;
        }

        return ['ip' => $ip, 'port' => $port];
    }
}
