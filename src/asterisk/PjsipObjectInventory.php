<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/**
 * Parse generated pjsip*_captain.conf for object ids that Apply can retire.
 * Transports are ignored - dropping transport-udp would take the box off the air.
 */
final class PjsipObjectInventory
{
    private const RETIRE = [
        'endpoint' => true,
        'aor' => true,
        'auth' => true,
        'identify' => true,
        'registration' => true,
    ];

    /**
     * @return list<array{type: string, id: string}>
     */
    public static function objects(string $contents): array
    {
        $out = [];
        $seen = [];
        $section = '';
        foreach (preg_split('/\R/', $contents) ?: [] as $line) {
            $line = trim((string) $line);
            if ($line === '' || str_starts_with($line, ';')) {
                continue;
            }
            if (preg_match('/^\[([^\]]+)\]/', $line, $m) === 1) {
                $section = trim($m[1]);
                continue;
            }
            if ($section === '' || preg_match('/^type\s*=\s*(\S+)/i', $line, $m) !== 1) {
                continue;
            }
            $type = strtolower($m[1]);
            if (!isset(self::RETIRE[$type])) {
                continue;
            }
            $key = $type . "\0" . $section;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = ['type' => $type, 'id' => $section];
        }

        return $out;
    }

    /**
     * Objects present in $next whose section body is new or different from $previous.
     *
     * @return list<array{type: string, id: string}>
     */
    public static function changed(string $previous, string $next): array
    {
        $before = self::sectionBodies($previous);
        $out = [];
        $seen = [];
        foreach (self::sectionBodies($next) as $key => $body) {
            if (($before[$key] ?? null) === $body || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            [$type, $id] = explode("\0", $key, 2);
            $out[] = ['type' => $type, 'id' => $id];
        }

        return $out;
    }

    /**
     * Live trunk PJSIP objects and the reserved anonymous endpoint(s) to destroy
     * before `pjsip reload` so every compiled SIP field replaces in-memory defaults.
     * SIP field (qualify 0, NAT flags, contact hop, REGISTER timers, …) replaces
     * in-memory defaults. Phone endpoints/AORs are never listed - WSS REGISTER stays.
     * Every Apply recreates current trunks even when the blob is unchanged, so a
     * prior in-place reload cannot leave the live AOR at an old contact or 60s qualify.
     *
     * @return list<array{type: string, id: string}>
     */
    public static function staleForReload(string $previous, string $next): array
    {
        $out = [];
        $seen = [];
        foreach (self::objects($next) as $obj) {
            $key = $obj['type'] . "\0" . $obj['id'];
            if (isset($seen[$key])) {
                continue;
            }
            $type = $obj['type'];
            $id = $obj['id'];
            $trunk = str_starts_with($id, 'trunk-')
                && ($type === 'endpoint' || $type === 'aor' || $type === 'identify'
                    || $type === 'auth' || $type === 'registration');
            $anonymous = $type === 'endpoint'
                && ($id === 'anonymous' || str_starts_with($id, 'anonymous@'));
            if (!$trunk && !$anonymous) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $obj;
        }

        return $out;
    }

    /**
     * @return array<string, string> type\0id => body
     */
    private static function sectionBodies(string $contents): array
    {
        $out = [];
        $section = '';
        $lines = [];
        $flush = static function () use (&$out, &$section, &$lines): void {
            if ($section === '' || $lines === []) {
                $section = '';
                $lines = [];

                return;
            }
            $type = '';
            foreach ($lines as $line) {
                if (preg_match('/^type\s*=\s*(\S+)/i', $line, $m) === 1) {
                    $type = strtolower($m[1]);
                    break;
                }
            }
            if ($type !== '' && isset(self::RETIRE[$type])) {
                $out[$type . "\0" . $section] = implode("\n", $lines);
            }
            $section = '';
            $lines = [];
        };
        foreach (preg_split('/\R/', $contents) ?: [] as $line) {
            $line = trim((string) $line);
            if ($line === '' || str_starts_with($line, ';')) {
                continue;
            }
            if (preg_match('/^\[([^\]]+)\]/', $line, $m) === 1) {
                $flush();
                $section = trim($m[1]);
                continue;
            }
            if ($section !== '') {
                $lines[] = $line;
            }
        }
        $flush();

        return $out;
    }

    public static function blobFromDirectory(string $dir): string
    {
        $dir = rtrim($dir, '/');
        if ($dir === '' || !is_dir($dir)) {
            return '';
        }
        $parts = [];
        $files = [...(glob($dir . '/pjsip*_captain.conf') ?: []), $dir . '/pjsip_custom.conf'];
        foreach ($files as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = file_get_contents($path);
            if (is_string($raw) && $raw !== '') {
                $parts[] = $raw;
            }
        }

        return implode("\n", $parts);
    }

    /**
     * @return list<array{type: string, id: string}>
     */
    public static function removed(string $previous, string $next): array
    {
        $keep = [];
        foreach (self::objects($next) as $obj) {
            $keep[$obj['type'] . "\0" . $obj['id']] = true;
        }
        $out = [];
        $seen = [];
        foreach (self::objects($previous) as $obj) {
            $key = $obj['type'] . "\0" . $obj['id'];
            if (isset($keep[$key]) || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $obj;
        }

        return $out;
    }

    public static function isSafeObjectId(string $id): bool
    {
        return $id !== '' && strlen($id) <= 190 && preg_match('/^[A-Za-z0-9][A-Za-z0-9._@-]*$/', $id) === 1;
    }

    /**
     * True when a generated endpoint is not in the live AMI list.
     * Soft `pjsip reload` can leave sorcery empty, or load the desk phones from
     * the wizard and skip a browser phone added afterwards. Apply then
     * module-reloads res_pjsip instead of asking an operator to SSH.
     *
     * @param list<string> $liveEndpointIds
     */
    public static function generatedEndpointsMissingFromLive(string $next, array $liveEndpointIds): bool
    {
        $expected = [];
        foreach (self::objects($next) as $obj) {
            if ($obj['type'] !== 'endpoint') {
                continue;
            }
            $expected[$obj['id']] = true;
        }
        if ($expected === []) {
            return false;
        }
        $live = [];
        foreach ($liveEndpointIds as $id) {
            $id = trim((string) $id);
            if ($id !== '' && isset($expected[$id])) {
                $live[$id] = true;
            }
        }

        return count($live) !== count($expected);
    }

    /**
     * New phone/auth objects, or an auth body change (password), need
     * `module reload res_pjsip.so`. Soft `pjsip reload` leaves a browser phone
     * created after the wizard on disk only, so the portal REGISTER is rejected.
     */
    public static function phoneAuthNeedsModuleReload(string $previous, string $next): bool
    {
        $before = self::sectionBodies($previous);
        foreach (self::sectionBodies($next) as $key => $body) {
            [$type] = explode("\0", $key, 2);
            if ($type !== 'endpoint' && $type !== 'auth') {
                continue;
            }
            if (!isset($before[$key])) {
                return true;
            }
            if ($type === 'auth' && $before[$key] !== $body) {
                return true;
            }
        }

        return false;
    }

    public static function isRetirableTrunkOrAnonymousId(string $id): bool
    {
        return str_starts_with($id, 'trunk-')
            || $id === 'anonymous'
            || str_starts_with($id, 'anonymous@');
    }

    /**
     * Deleted trunks and reserved anonymous endpoints need `module reload res_pjsip.so`.
     * `pjsip reload` leaves objects that disappeared from conf still loaded.
     *
     * @param list<array{type?: string, id?: string}> $objects
     */
    public static function removedRequiresPjsipModuleReload(array $objects): bool
    {
        foreach ($objects as $obj) {
            if (self::isRetirableTrunkOrAnonymousId(trim((string) ($obj['id'] ?? '')))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Live trunk/anonymous objects that are no longer in generated conf (file already
     * dropped them, so a later Apply has an empty `removed()` snapshot).
     *
     * @param list<string> $liveEndpointIds
     * @param list<string> $liveRegistrationIds
     * @return list<array{type: string, id: string}>
     */
    public static function liveOrphans(string $next, array $liveEndpointIds, array $liveRegistrationIds): array
    {
        $keep = [];
        foreach (self::objects($next) as $obj) {
            $keep[$obj['type'] . "\0" . $obj['id']] = true;
        }
        $out = [];
        $seen = [];
        $add = static function (string $type, string $id) use (&$out, &$seen, $keep): void {
            $id = trim($id);
            $key = $type . "\0" . $id;
            if ($id === '' || isset($keep[$key]) || isset($seen[$key]) || !self::isSafeObjectId($id)) {
                return;
            }
            $seen[$key] = true;
            $out[] = ['type' => $type, 'id' => $id];
        };
        foreach ($liveEndpointIds as $id) {
            $id = trim((string) $id);
            if (!self::isRetirableTrunkOrAnonymousId($id) || isset($keep['endpoint' . "\0" . $id])) {
                continue;
            }
            $add('endpoint', $id);
            $add('aor', $id);
            if (str_starts_with($id, 'trunk-')) {
                $add('auth', $id . '-auth');
                $add('identify', $id . '-identify');
                $add('registration', $id . '-reg');
            }
        }
        foreach ($liveRegistrationIds as $id) {
            $id = trim((string) $id);
            if (!str_starts_with($id, 'trunk-') || isset($keep['registration' . "\0" . $id])) {
                continue;
            }
            $add('registration', $id);
        }

        return $out;
    }

    /**
     * AMI CLI to retire objects. Registration and identify must go before the
     * endpoint - Asterisk refuses to destroy an endpoint a live REGISTER still
     * references. `pjsip send unregister` takes the registration object name.
     *
     * @param list<array{type?: string, id?: string}> $objects
     * @return list<string>
     */
    public static function destroyCommands(array $objects): array
    {
        $allowed = [
            'registration' => 1,
            'identify' => 2,
            'endpoint' => 3,
            'aor' => 4,
            'auth' => 5,
        ];
        $uniq = [];
        foreach ($objects as $obj) {
            $type = strtolower(trim((string) ($obj['type'] ?? '')));
            $id = trim((string) ($obj['id'] ?? ''));
            if (!isset($allowed[$type]) || !self::isSafeObjectId($id)) {
                continue;
            }
            $uniq[$type . "\0" . $id] = ['type' => $type, 'id' => $id, 'ord' => $allowed[$type]];
        }
        uasort($uniq, static fn (array $a, array $b): int => $a['ord'] <=> $b['ord'] ?: strcmp($a['id'], $b['id']));
        $cmds = [];
        foreach ($uniq as $obj) {
            if ($obj['type'] === 'registration') {
                $cmds[] = 'pjsip send unregister ' . $obj['id'];
            }
            $cmds[] = 'pjsip destroy ' . $obj['type'] . ' ' . $obj['id'];
        }

        return $cmds;
    }

    /**
     * Endpoint + AOR + auth that belong to one phone identity.
     *
     * @return list<array{type: string, id: string}>
     */
    public static function retireIdentity(string $endpointId): array
    {
        $id = trim($endpointId);
        if ($id === '') {
            return [];
        }

        return [
            ['type' => 'endpoint', 'id' => $id],
            ['type' => 'aor', 'id' => $id],
            ['type' => 'auth', 'id' => EndpointName::authForEndpoint($id)],
        ];
    }
}
