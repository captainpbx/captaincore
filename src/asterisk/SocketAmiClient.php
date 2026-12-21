<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

use RuntimeException;

/**
 * Short-lived AMI actions (ping / registrations). Events stay on a separate pump connection.
 */
final class SocketAmiClient implements AmiClient
{
    private const PING_CACHE_TTL = 2.0;

    /** @var array{ok: bool, until: float}|null */
    private static ?array $pingCache = null;

    /** @var array{until: float, rows: array<string, array{status: string, server_uri: string, client_uri: string, endpoint: string}>}|null */
    private static ?array $outboundRegCache = null;

    /** Reused while runBatch() is active so AstDB / reloads share one login. */
    private ?AmiSocket $batchSocket = null;

    public function __construct(
        private readonly AmiConnectionConfig $config,
    ) {
    }

    public function ping(): bool
    {
        $now = microtime(true);
        if (self::$pingCache !== null && $now < self::$pingCache['until']) {
            return self::$pingCache['ok'];
        }
        $file = $this->pingCacheFile();
        if (is_string($file) && is_readable($file)) {
            $raw = @file_get_contents($file);
            if (is_string($raw) && preg_match('/^(0|1) (\d+(?:\.\d+)?)$/', trim($raw), $m) === 1) {
                $until = (float) $m[2];
                if ($now < $until) {
                    $ok = $m[1] === '1';
                    self::$pingCache = ['ok' => $ok, 'until' => $until];

                    return $ok;
                }
            }
        }
        $ok = $this->pingLive();
        $until = $now + self::PING_CACHE_TTL;
        self::$pingCache = ['ok' => $ok, 'until' => $until];
        if (is_string($file)) {
            @file_put_contents($file, ($ok ? '1' : '0') . ' ' . sprintf('%.3F', $until), LOCK_EX);
        }

        return $ok;
    }

    private function pingLive(): bool
    {
        if (!$this->config->isConfigured() || $this->config->secret() === null) {
            return false;
        }
        try {
            $socket = $this->login(false);
            $socket->send([
                'Action' => 'Ping',
                'ActionID' => 'ping-' . bin2hex(random_bytes(4)),
            ]);
            $ok = false;
            $deadline = microtime(true) + 3.0;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if (strcasecmp($frame->get('Response'), 'Success') === 0
                    || strcasecmp($frame->get('Ping'), 'Pong') === 0) {
                    $ok = true;
                    break;
                }
            }
            $socket->close();

            return $ok;
        } catch (\Throwable) {
            return false;
        }
    }

    private function pingCacheFile(): ?string
    {
        $dir = getenv('CAPTAIN_DATADIR');
        if (is_string($dir) && $dir !== '') {
            $tmp = rtrim($dir, '/') . '/tmp';
            if (is_dir($tmp) && is_writable($tmp)) {
                return $tmp . '/ami-ping.cache';
            }
        }
        $tmp = sys_get_temp_dir();

        return $tmp !== '' ? $tmp . '/captain-ami-ping.cache' : null;
    }

    public function registrations(): array
    {
        if (!$this->config->isConfigured() || $this->config->secret() === null) {
            return [];
        }
        try {
            $socket = $this->login(false);
            $actionId = 'reg-' . bin2hex(random_bytes(4));
            $socket->send([
                'Action' => 'PJSIPShowEndpoints',
                'ActionID' => $actionId,
            ]);
            $out = [];
            $deadline = microtime(true) + 5.0;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if ($frame->get('ActionID') !== '' && $frame->get('ActionID') !== $actionId) {
                    continue;
                }
                if (strcasecmp($frame->eventName(), 'EndpointList') === 0) {
                    $object = $frame->get('ObjectName') ?: $frame->get('Endpoint');
                    if ($object !== '') {
                        $deviceState = strtolower($frame->get('DeviceState') ?: $frame->get('Contacts'));
                        $out[$object] = $deviceState !== '' && $deviceState !== 'unavailable' && $deviceState !== 'unknown';
                    }
                }
                if (strcasecmp($frame->eventName(), 'EndpointListComplete') === 0) {
                    break;
                }
            }
            $socket->close();

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    public function outboundRegistrations(): ?array
    {
        $now = microtime(true);
        if (self::$outboundRegCache !== null && $now < self::$outboundRegCache['until']) {
            return self::$outboundRegCache['rows'];
        }
        if (!$this->config->isConfigured() || $this->config->secret() === null) {
            return null;
        }
        try {
            $socket = $this->login(false);
            $actionId = 'oreg-' . bin2hex(random_bytes(4));
            $socket->send([
                'Action' => 'PJSIPShowRegistrationsOutbound',
                'ActionID' => $actionId,
            ]);
            $out = [];
            $deadline = $now + 5.0;
            $complete = false;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if ($frame->get('ActionID') !== '' && $frame->get('ActionID') !== $actionId) {
                    continue;
                }
                if (strcasecmp($frame->get('Response'), 'Error') === 0) {
                    $socket->close();

                    return null;
                }
                $event = $frame->eventName();
                if (strcasecmp($event, 'OutboundRegistrationDetail') === 0
                    || strcasecmp($event, 'OutboundRegistrationEntry') === 0) {
                    $id = $frame->get('ObjectName') ?: $frame->get('OutboundRegistration');
                    if ($id === '') {
                        continue;
                    }
                    $out[$id] = [
                        'status' => strtolower($frame->get('Status') ?: $frame->get('State')),
                        'server_uri' => $frame->get('ServerUri') ?: $frame->get('ServerURI'),
                        'client_uri' => $frame->get('ClientUri') ?: $frame->get('ClientURI'),
                        'endpoint' => $frame->get('Endpoint'),
                    ];
                }
                if (strcasecmp($event, 'OutboundRegistrationDetailComplete') === 0
                    || strcasecmp($event, 'OutboundRegistrationEntryComplete') === 0) {
                    $complete = true;
                    break;
                }
            }
            $socket->close();
            if (!$complete && $out === []) {
                return null;
            }
            self::$outboundRegCache = ['until' => microtime(true) + 4.0, 'rows' => $out];

            return $out;
        } catch (\Throwable) {
            return null;
        }
    }

    public function endpointStates(): array
    {
        if (!$this->config->isConfigured() || $this->config->secret() === null) {
            return [];
        }
        try {
            $socket = $this->login(false);
            $actionId = 'st-' . bin2hex(random_bytes(4));
            $socket->send([
                'Action' => 'PJSIPShowEndpoints',
                'ActionID' => $actionId,
            ]);
            $out = [];
            $deadline = microtime(true) + 5.0;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if ($frame->get('ActionID') !== '' && $frame->get('ActionID') !== $actionId) {
                    continue;
                }
                if (strcasecmp($frame->eventName(), 'EndpointList') === 0) {
                    $object = $frame->get('ObjectName') ?: $frame->get('Endpoint');
                    if ($object !== '') {
                        $out[$object] = strtolower($frame->get('DeviceState') ?: $frame->get('Contacts'));
                    }
                }
                if (strcasecmp($frame->eventName(), 'EndpointListComplete') === 0) {
                    break;
                }
            }
            $socket->close();

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    public function endpointContacts(): array
    {
        if (!$this->config->isConfigured() || $this->config->secret() === null) {
            return [];
        }
        try {
            $socket = $this->login(false);
            $actionId = 'contacts-' . bin2hex(random_bytes(4));
            $socket->send([
                'Action' => 'PJSIPShowContacts',
                'ActionID' => $actionId,
            ]);
            /** @var array<string, list<array<string, mixed>>> $byEndpoint */
            $byEndpoint = [];
            $deadline = microtime(true) + 8.0;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if ($frame->get('ActionID') !== '' && $frame->get('ActionID') !== $actionId) {
                    continue;
                }
                $event = $frame->eventName();
                if (strcasecmp($event, 'ContactList') === 0 || strcasecmp($event, 'ContactStatusDetail') === 0) {
                    $objectName = $frame->get('ObjectName') ?: $frame->get('ID');
                    $endpoint = ContactEndpointKey::resolve(
                        $frame->get('EndpointName'),
                        $frame->get('Endpoint'),
                        $frame->get('AOR'),
                        $objectName,
                    );
                    if ($endpoint === '') {
                        continue;
                    }
                    $uri = $frame->get('URI') ?: $frame->get('Uri') ?: '';
                    $via = $frame->get('ViaAddr') ?: $frame->get('ViaAddress') ?: '';
                    $viaPort = $frame->get('ViaPort');
                    $deviceIp = ContactHost::deviceDisplay($uri);
                    $networkIp = $via !== '' ? $via : null;
                    if ($networkIp === null && $deviceIp !== null) {
                        $networkIp = $deviceIp;
                    }
                    $status = strtolower($frame->get('Status') ?: $frame->get('QualifyStatus') ?: $frame->get('ContactStatus') ?: '');
                    $rttMs = $this->parseRttMs(
                        $frame->get('RoundtripUsec') ?: $frame->get('RTT') ?: '',
                        $status,
                    );
                    $ua = $frame->get('UserAgent');
                    $hash = ContactInstanceKey::hashFromObjectName($objectName)
                        ?: (($frame->get('ID') !== '' ? ContactInstanceKey::hashFromObjectName($frame->get('ID')) : null));
                    $expiration = $frame->get('ExpirationTime') ?: $frame->get('RegExpire') ?: '';
                    $item = [
                        'uri' => $uri !== '' ? $uri : null,
                        'hash' => $hash,
                        'device_ip' => $deviceIp,
                        'network_ip' => $networkIp,
                        'via_port' => $viaPort !== '' && is_numeric($viaPort) ? (int) $viaPort : null,
                        'user_agent' => $ua !== '' ? $ua : null,
                        'rtt_ms' => $rttMs,
                        'qualify_status' => $status !== '' ? $status : null,
                        'status' => $status !== '' ? $status : null,
                        'expiration' => $expiration !== '' ? $expiration : null,
                    ];
                    $item['contact_key'] = ContactInstanceKey::fromContact($item);
                    $byEndpoint[$endpoint][] = $item;
                }
            if (strcasecmp($event, 'ContactListComplete') === 0) {
                    break;
                }
            }

            $maxContacts = $this->fetchAorMaxContacts($socket);
            $socket->close();

            $out = [];
            foreach ($byEndpoint as $endpoint => $items) {
                $deviceIps = [];
                $networkIps = [];
                $userAgents = [];
                $worstRtt = null;
                $worstQualify = null;
                $rank = ['unavail' => 3, 'unreachable' => 3, 'unknown' => 2, 'avail' => 1, 'reachable' => 1, 'nonqual' => 1, 'nonqualified' => 1, 'created' => 0, 'removed' => 0];
                foreach ($items as $item) {
                    $dip = isset($item['device_ip']) ? (string) $item['device_ip'] : '';
                    $nip = isset($item['network_ip']) ? (string) $item['network_ip'] : '';
                    $ua = isset($item['user_agent']) ? (string) $item['user_agent'] : '';
                    if ($dip !== '' && !in_array($dip, $deviceIps, true)) {
                        $deviceIps[] = $dip;
                    }
                    if ($nip !== '' && !in_array($nip, $networkIps, true)) {
                        $networkIps[] = $nip;
                    }
                    if ($ua !== '' && !in_array($ua, $userAgents, true)) {
                        $userAgents[] = $ua;
                    }
                    $rtt = isset($item['rtt_ms']) && is_numeric($item['rtt_ms']) ? (int) $item['rtt_ms'] : null;
                    if ($rtt !== null && ($worstRtt === null || $rtt > $worstRtt)) {
                        $worstRtt = $rtt;
                    }
                    $qs = isset($item['qualify_status']) ? (string) $item['qualify_status'] : '';
                    $newRank = $rank[$qs] ?? 0;
                    $curRank = ($worstQualify !== null && isset($rank[$worstQualify])) ? $rank[$worstQualify] : -1;
                    if ($qs !== '' && $newRank >= $curRank) {
                        $worstQualify = $qs;
                    }
                }
                $first = $items[0];
                $out[$endpoint] = [
                    'device_ip' => $deviceIps[0] ?? ($first['device_ip'] ?? null),
                    'network_ip' => $networkIps[0] ?? ($first['network_ip'] ?? null),
                    'device_ips' => $deviceIps,
                    'network_ips' => $networkIps,
                    'user_agent' => $userAgents[0] ?? ($first['user_agent'] ?? null),
                    'user_agents' => $userAgents,
                    'rtt_ms' => $worstRtt,
                    'qualify_status' => $worstQualify ?? ($first['qualify_status'] ?? null),
                    'contact_count' => count($items),
                    'max_contacts' => $maxContacts[$endpoint] ?? null,
                    'items' => $items,
                ];
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, int> aor/endpoint id => max_contacts
     */
    private function fetchAorMaxContacts(AmiSocket $socket): array
    {
        $actionId = 'aors-' . bin2hex(random_bytes(4));
        $socket->send([
            'Action' => 'PJSIPShowAors',
            'ActionID' => $actionId,
        ]);
        $out = [];
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $frame = $socket->readFrame(0.5);
            if ($frame === null) {
                continue;
            }
            if ($frame->get('ActionID') !== '' && $frame->get('ActionID') !== $actionId) {
                continue;
            }
            $event = $frame->eventName();
            if (strcasecmp($event, 'AorList') === 0) {
                $name = $frame->get('ObjectName') ?: $frame->get('Aor') ?: $frame->get('AOR');
                $max = $frame->get('MaxContacts') ?: $frame->get('Maxcontacts');
                if ($name !== '' && $max !== '' && is_numeric($max)) {
                    $out[$name] = (int) $max;
                }
            }
            if (strcasecmp($event, 'AorListComplete') === 0) {
                break;
            }
        }

        return $out;
    }

    private function parseRttMs(string $rttUsec, string $status): ?int
    {
        if ($rttUsec === '' || !is_numeric($rttUsec) || strcasecmp($rttUsec, 'nan') === 0) {
            return null;
        }
        $n = (float) $rttUsec;
        if (!is_finite($n) || $n < 0) {
            return null;
        }
        $rttMs = $n > 10000 ? (int) round($n / 1000) : (int) round($n);
        if ($rttMs === 0 && str_contains($status, 'nonqual')) {
            return null;
        }

        return $rttMs;
    }

    public function setCustomDeviceState(string $device, string $state): void
    {
        if (!$this->config->isConfigured() || $this->config->secret() === null) {
            return;
        }
        $device = trim($device);
        $state = strtoupper(trim($state));
        if ($device === '' || $state === '') {
            return;
        }
        if (!str_starts_with($device, 'Custom:')) {
            $device = 'Custom:' . $device;
        }
        $this->runCliCommand('devstate change ' . $device . ' ' . $state, 2.0);
    }

    public function databasePut(string $family, string $key, string $value): void
    {
        $family = $this->astDbToken($family);
        $key = $this->astDbToken($key);
        $value = trim($value);
        if ($family === null || $key === null || $value === '' || preg_match('/[\s"]/', $value) === 1) {
            return;
        }
        $this->runCliCommand('database put ' . $family . ' ' . $key . ' ' . $value, 3.0);
    }

    public function databaseDel(string $family, string $key): void
    {
        $family = $this->astDbToken($family);
        $key = $this->astDbToken($key);
        if ($family === null || $key === null) {
            return;
        }
        $this->runCliCommand('database del ' . $family . ' ' . $key, 3.0);
    }

    public function databaseTree(string $family): array
    {
        $family = $this->astDbToken($family);
        if ($family === null || !$this->config->isConfigured() || $this->config->secret() === null) {
            return [];
        }
        $out = [];
        try {
            $socket = $this->login(true);
            $actionId = 'db-' . bin2hex(random_bytes(4));
            $socket->send(['Action' => 'DBGetTree', 'Family' => $family, 'ActionID' => $actionId]);
            $deadline = microtime(true) + 5.0;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if ($frame->get('ActionID') !== '' && $frame->get('ActionID') !== $actionId) {
                    continue;
                }
                if (strcasecmp($frame->get('Response'), 'Error') === 0) {
                    break;
                }
                $event = $frame->eventName();
                if (strcasecmp($event, 'DBGetTreeResponse') === 0) {
                    $key = ltrim($frame->get('Key'), '/');
                    $prefix = $family . '/';
                    $out[str_starts_with($key, $prefix) ? substr($key, strlen($prefix)) : $key] = $frame->get('Val');
                } elseif (strcasecmp($event, 'DBGetTreeComplete') === 0) {
                    break;
                }
            }
            $socket->close();
        } catch (\Throwable) {
            return $out;
        }

        return $out;
    }

    private function astDbToken(string $token): ?string
    {
        $token = trim($token);
        if ($token === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $token) !== 1) {
            return null;
        }

        return $token;
    }

    public function destroyPjsipObjects(array $objects): void
    {
        $cmds = $this->pjsipDestroyCommands($objects);
        if ($cmds === []) {
            return;
        }
        $cmds[] = 'module reload res_pjsip_mwi.so';
        $cmds[] = 'module reload res_mwi_devstate.so';
        $this->runCliCommands($cmds, 3.0);
    }

    /**
     * @param list<array{type?: string, id?: string}> $objects
     * @return list<string>
     */
    private function pjsipDestroyCommands(array $objects): array
    {
        return PjsipObjectInventory::destroyCommands($objects);
    }

    public function moveVoicemail(string $mailbox, string $context, string $fromFolder, string $messageId, string $toFolder): void
    {
        $box = trim($mailbox);
        $ctx = trim($context);
        $from = trim($fromFolder);
        $id = trim($messageId);
        $to = trim($toFolder);
        if (!self::voicemailArgs([$box, $ctx, $id], [$from, $to])) {
            return;
        }
        $this->runCliCommand(
            'voicemail move ' . $box . ' ' . $ctx . ' ' . $from . ' ' . $id . ' ' . $to,
            5.0,
        );
    }

    public function removeVoicemail(string $mailbox, string $context, string $folder, string $messageId): void
    {
        $args = array_map(trim(...), [$mailbox, $context, $folder, $messageId]);
        if (self::voicemailArgs([$args[0], $args[1], $args[3]], [$args[2]])) {
            $this->runCliCommand('voicemail remove ' . implode(' ', $args), 5.0);
        }
    }

    /**
     * @param list<string> $tokens
     * @param list<string> $folders
     */
    private static function voicemailArgs(array $tokens, array $folders): bool
    {
        foreach ($tokens as $token) {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $token) !== 1) {
                return false;
            }
        }

        return array_diff($folders, ['INBOX', 'Old', 'Work', 'Family', 'Friends', 'Urgent']) === [];
    }

    public function reloadGeneratedConfig(bool $reloadPjsip = true, bool $reloadPjsipModule = false): void
    {
        if ($reloadPjsip) {
            if ($reloadPjsipModule) {
                // Transports with allow_reload=no are skipped by `pjsip reload`.
                // UDP/TCP/TLS bind/NAT/TLS, [global] (identifier order), and
                // deleted trunks need a module reload - `pjsip reload` leaves
                // objects that disappeared from conf still loaded. Not `core reload`.
                $this->runCliCommands(['module reload res_pjsip.so'], 20.0);
            } else {
                // In-place sorcery reload. Keeps WSS transports and portal REGISTER.
                $this->runCliCommands(['pjsip reload'], 20.0);
            }
            $this->runCliCommands([
                'module reload res_pjsip_mwi.so',
                'module reload res_mwi_devstate.so',
            ], 8.0);
        }
        $this->runCliCommands([
            'module reload res_parking.so',
            'module reload res_musiconhold.so',
            'module reload app_queue.so',
            'module reload app_confbridge.so',
            'module reload app_voicemail.so',
            'module reload res_rtp_asterisk.so',
            'module reload features',
            'module reload logger',
            'module reload udptl',
            'module reload indications',
            'module reload acl',
            'dialplan reload',
        ], 8.0);
    }

    public function sendOutboundRegisters(array $registrationIds): void
    {
        $cmds = [];
        foreach ($registrationIds as $id) {
            $id = trim((string) $id);
            if (!PjsipObjectInventory::isSafeObjectId($id)) {
                continue;
            }
            $cmds[] = 'pjsip send register ' . $id;
        }
        $this->runCliCommands($cmds, 8.0);
    }

    public function reloadDialplan(): void
    {
        $this->runCliCommand('dialplan reload', 5.0);
    }

    private function runCliCommand(string $cmd, float $timeout): void
    {
        $this->runCliCommands([$cmd], $timeout);
    }

    /**
     * @param list<string> $cmds
     */
    private function runCliCommands(array $cmds, float $timeout): void
    {
        if ($cmds === [] || !$this->config->isConfigured() || $this->config->secret() === null) {
            return;
        }
        try {
            $this->withActionSocket(function (AmiSocket $socket) use ($cmds, $timeout): void {
                foreach ($cmds as $cmd) {
                    $cmd = trim($cmd);
                    if ($cmd === '') {
                        continue;
                    }
                    $socket->send([
                        'Action' => 'Command',
                        'Command' => $cmd,
                        'ActionID' => 'reload-' . bin2hex(random_bytes(4)),
                    ]);
                    $deadline = microtime(true) + $timeout;
                    while (microtime(true) < $deadline) {
                        $frame = $socket->readFrame(0.5);
                        if ($frame === null) {
                            continue;
                        }
                        if (strcasecmp($frame->get('Response'), 'Follows') === 0
                            || strcasecmp($frame->get('Response'), 'Success') === 0
                            || strcasecmp($frame->get('Response'), 'Error') === 0) {
                            break;
                        }
                    }
                }
            });
        } catch (\Throwable) {
            // Caller already wrote files; operator can reload manually.
        }
    }

    /**
     * @param callable(): void $work
     */
    public function runBatch(callable $work): void
    {
        if ($this->batchSocket !== null) {
            $work();

            return;
        }
        $opened = false;
        if ($this->config->isConfigured() && $this->config->secret() !== null) {
            try {
                $this->batchSocket = $this->login(false);
                $opened = true;
            } catch (\Throwable) {
                $this->batchSocket = null;
            }
        }
        try {
            $work();
        } finally {
            if ($opened && $this->batchSocket !== null) {
                $this->batchSocket->close();
            }
            $this->batchSocket = null;
        }
    }

    /**
     * @template T
     * @param callable(AmiSocket): T $fn
     * @return T
     */
    private function withActionSocket(callable $fn): mixed
    {
        if ($this->batchSocket !== null) {
            return $fn($this->batchSocket);
        }
        $socket = $this->login(false);
        try {
            return $fn($socket);
        } finally {
            $socket->close();
        }
    }

    public function queueAction(string $action, array $fields): bool
    {
        $allowed = [
            'QueueAdd' => true,
            'QueueRemove' => true,
            'QueuePause' => true,
            'QueuePenalty' => true,
            'QueueChangePriorityCaller' => true,
        ];
        if (!isset($allowed[$action]) || !$this->config->isConfigured() || $this->config->secret() === null) {
            return false;
        }
        $body = ['Action' => $action, 'ActionID' => 'q-' . bin2hex(random_bytes(4))];
        foreach ($fields as $key => $value) {
            if ($value === '') {
                continue;
            }
            $body[$key] = $value;
        }
        try {
            return $this->withActionSocket(function (AmiSocket $socket) use ($body): bool {
                $socket->send($body);
                $deadline = microtime(true) + 2.0;
                while (microtime(true) < $deadline) {
                    $frame = $socket->readFrame(0.3);
                    if ($frame === null) {
                        continue;
                    }
                    if (strcasecmp($frame->get('Response'), 'Success') === 0) {
                        return true;
                    }
                    if (strcasecmp($frame->get('Response'), 'Error') === 0) {
                        return false;
                    }
                }

                return false;
            });
        } catch (\Throwable) {
            return false;
        }
    }

    public function conferenceAction(string $action, array $fields): bool
    {
        $allowed = [
            'ConfbridgeMute' => true,
            'ConfbridgeUnmute' => true,
            'ConfbridgeKick' => true,
            'ConfbridgeLock' => true,
            'ConfbridgeUnlock' => true,
        ];
        if (!isset($allowed[$action]) || !$this->config->isConfigured() || $this->config->secret() === null) {
            return false;
        }
        $body = ['Action' => $action, 'ActionID' => 'c-' . bin2hex(random_bytes(4))];
        foreach ($fields as $key => $value) {
            if ($value === '') {
                continue;
            }
            $body[$key] = $value;
        }
        try {
            return $this->withActionSocket(function (AmiSocket $socket) use ($body): bool {
                $socket->send($body);
                $deadline = microtime(true) + 2.0;
                while (microtime(true) < $deadline) {
                    $frame = $socket->readFrame(0.3);
                    if ($frame === null) {
                        continue;
                    }
                    if (strcasecmp($frame->get('Response'), 'Success') === 0) {
                        return true;
                    }
                    if (strcasecmp($frame->get('Response'), 'Error') === 0) {
                        return false;
                    }
                }

                return false;
            });
        } catch (\Throwable) {
            return false;
        }
    }

    public function conferenceList(string $conference): array
    {
        $conference = trim($conference);
        if ($conference === '' || !$this->config->isConfigured() || $this->config->secret() === null) {
            return [];
        }
        $out = [];
        try {
            // Asterisk 22 emits ConfbridgeList via the event bus. Events: off
            // (action-socket default) drops those frames - Live then looks empty.
            $socket = $this->login(true);
            $actionId = 'cl-' . bin2hex(random_bytes(4));
            $socket->send([
                'Action' => 'ConfbridgeList',
                'Conference' => $conference,
                'ActionID' => $actionId,
            ]);
            $deadline = microtime(true) + 5.0;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if ($frame->get('ActionID') !== '' && $frame->get('ActionID') !== $actionId) {
                    continue;
                }
                $event = $frame->eventName();
                if (strcasecmp($event, 'ConfbridgeList') === 0 || strcasecmp($event, 'ConfbridgeListItem') === 0) {
                    $channel = $frame->get('Channel');
                    if ($channel === '') {
                        continue;
                    }
                    $out[] = [
                        'channel' => $channel,
                        'caller_number' => $frame->get('CallerIDNum') ?: $frame->get('CallerIDnum'),
                        'caller_name' => $frame->get('CallerIDName'),
                        'admin' => $this->amiYes($frame->get('Admin')),
                        'muted' => $this->amiYes($frame->get('Muted')),
                        'talking' => $this->amiYes($frame->get('Talking')),
                        'uniqueid' => $frame->get('Uniqueid') ?: $frame->get('UniqueID'),
                        'linkedid' => $frame->get('Linkedid') ?: $frame->get('LinkedID'),
                    ];
                }
                if (strcasecmp($event, 'ConfbridgeListComplete') === 0
                    || strcasecmp($frame->get('Response'), 'Error') === 0) {
                    break;
                }
            }
            $socket->close();
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    public function originateApplication(array $fields): bool
    {
        $channel = trim((string) ($fields['channel'] ?? ''));
        $application = trim((string) ($fields['application'] ?? ''));
        if ($channel === '' || $application === '' || !$this->config->isConfigured() || $this->config->secret() === null) {
            return false;
        }
        $timeout = (int) ($fields['timeout'] ?? 25000);
        if ($timeout < 5000) {
            $timeout = 25000;
        }
        $body = [
            'Action' => 'Originate',
            'ActionID' => 'orig-' . bin2hex(random_bytes(4)),
            'Channel' => $channel,
            'Application' => $application,
            'Data' => (string) ($fields['data'] ?? ''),
            'CallerID' => (string) ($fields['callerid'] ?? 'Coach'),
            'Timeout' => (string) $timeout,
            'Async' => 'true',
        ];
        try {
            $socket = $this->login(false);
            $socket->send($body);
            $deadline = microtime(true) + 3.0;
            $ok = false;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.3);
                if ($frame === null) {
                    continue;
                }
                $response = strtolower($frame->get('Response'));
                if ($response === 'success') {
                    $ok = true;
                    break;
                }
                if ($response === 'error') {
                    break;
                }
            }
            $socket->close();

            return $ok;
        } catch (\Throwable) {
            return false;
        }
    }

    public function originateDialplan(array $fields): bool
    {
        $channel = trim((string) ($fields['channel'] ?? ''));
        $context = trim((string) ($fields['context'] ?? ''));
        $exten = trim((string) ($fields['exten'] ?? ''));
        if ($channel === '' || $context === '' || $exten === '' || !$this->config->isConfigured() || $this->config->secret() === null) {
            return false;
        }
        $timeout = (int) ($fields['timeout'] ?? 30000);
        if ($timeout < 5000) {
            $timeout = 30000;
        }
        $actionId = trim((string) ($fields['action_id'] ?? ''));
        $body = [
            'Action' => 'Originate',
            'ActionID' => $actionId !== '' ? $actionId : 'orig-' . bin2hex(random_bytes(4)),
            'Channel' => $channel,
            'Context' => $context,
            'Exten' => $exten,
            'Priority' => (string) ($fields['priority'] ?? '1'),
            'Timeout' => (string) $timeout,
            'Async' => 'true',
        ];
        $callerId = trim((string) ($fields['callerid'] ?? ''));
        if ($callerId !== '') {
            $body['CallerID'] = $callerId;
        }
        // Account code on the originated channel, so CDR/CEL can tie every leg to the tenant from the start.
        $account = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($fields['account'] ?? '')) ?? '';
        if ($account !== '') {
            $body['Account'] = $account;
        }
        $variables = [];
        foreach ($fields['variables'] ?? [] as $name => $value) {
            $name = (string) $name;
            if (preg_match('/^_{0,2}[A-Za-z][A-Za-z0-9_]*$/', $name) !== 1) {
                continue;
            }
            $variables[] = $name . '=' . str_replace(["\r", "\n"], '', (string) $value);
        }
        try {
            $socket = $this->login(false);
            if ($variables !== []) {
                $body['Variable'] = $variables;
            }
            $socket->send($body);
            $deadline = microtime(true) + 3.0;
            $ok = false;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.3);
                if ($frame === null) {
                    continue;
                }
                $response = strtolower($frame->get('Response'));
                if ($response === 'success') {
                    $ok = true;
                    break;
                }
                if ($response === 'error') {
                    break;
                }
            }
            $socket->close();

            return $ok;
        } catch (\Throwable) {
            return false;
        }
    }

    public function action(string $action, array $fields): bool
    {
        if (preg_match('/^[A-Za-z]{2,40}$/', $action) !== 1 || !$this->config->isConfigured() || $this->config->secret() === null) {
            return false;
        }
        $body = ['Action' => $action, 'ActionID' => 'act-' . bin2hex(random_bytes(4))];
        foreach ($fields as $k => $v) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9]{0,40}$/', (string) $k) === 1) {
                $body[(string) $k] = str_replace(["\r", "\n"], '', (string) $v);
            }
        }
        try {
            $socket = $this->login(false);
            $socket->send($body);
            $deadline = microtime(true) + 3.0;
            $ok = false;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.3);
                if ($frame === null) {
                    continue;
                }
                if (strcasecmp($frame->get('Response'), 'Success') === 0) {
                    $ok = true;
                    break;
                }
                if (strcasecmp($frame->get('Response'), 'Error') === 0) {
                    break;
                }
            }
            $socket->close();

            return $ok;
        } catch (\Throwable) {
            return false;
        }
    }

    public function redirect(string $channel, string $context, string $exten, string $priority = '1'): bool
    {
        $channel = trim($channel);
        $context = trim($context);
        $exten = trim($exten);
        $priority = trim($priority) !== '' ? trim($priority) : '1';
        if ($channel === '' || $context === '' || $exten === '' || !$this->config->isConfigured() || $this->config->secret() === null) {
            return false;
        }
        $body = [
            'Action' => 'Redirect',
            'ActionID' => 'redir-' . bin2hex(random_bytes(4)),
            'Channel' => $channel,
            'Context' => $context,
            'Exten' => $exten,
            'Priority' => $priority,
        ];
        try {
            $socket = $this->login(false);
            $socket->send($body);
            $deadline = microtime(true) + 2.0;
            $ok = false;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.3);
                if ($frame === null) {
                    continue;
                }
                if (strcasecmp($frame->get('Response'), 'Success') === 0) {
                    $ok = true;
                    break;
                }
                if (strcasecmp($frame->get('Response'), 'Error') === 0) {
                    break;
                }
            }
            $socket->close();

            return $ok;
        } catch (\Throwable) {
            return false;
        }
    }

    public function setVar(string $channel, string $variable, string $value): bool
    {
        $channel = trim($channel);
        $variable = trim($variable);
        if ($channel === '' || $variable === '' || !$this->config->isConfigured() || $this->config->secret() === null) {
            return false;
        }
        $body = [
            'Action' => 'Setvar',
            'ActionID' => 'svar-' . bin2hex(random_bytes(4)),
            'Channel' => $channel,
            'Variable' => $variable,
            'Value' => $value,
        ];
        try {
            $socket = $this->login(false);
            $socket->send($body);
            $deadline = microtime(true) + 2.0;
            $ok = false;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.3);
                if ($frame === null) {
                    continue;
                }
                if (strcasecmp($frame->get('Response'), 'Success') === 0) {
                    $ok = true;
                    break;
                }
                if (strcasecmp($frame->get('Response'), 'Error') === 0) {
                    break;
                }
            }
            $socket->close();

            return $ok;
        } catch (\Throwable) {
            return false;
        }
    }

    public function coreShowChannels(): array
    {
        if (!$this->config->isConfigured() || $this->config->secret() === null) {
            return [];
        }
        $out = [];
        try {
            $socket = $this->login(true);
            $actionId = 'ch-' . bin2hex(random_bytes(4));
            $socket->send([
                'Action' => 'CoreShowChannels',
                'ActionID' => $actionId,
            ]);
            $deadline = microtime(true) + 5.0;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if ($frame->get('ActionID') !== '' && $frame->get('ActionID') !== $actionId) {
                    continue;
                }
                $event = $frame->eventName();
                if (strcasecmp($event, 'CoreShowChannel') === 0) {
                    $channel = $frame->get('Channel');
                    if ($channel === '') {
                        continue;
                    }
                    $out[] = [
                        'channel' => $channel,
                        'endpoint' => PjsipChannelName::endpoint($channel),
                        'state' => $frame->get('ChannelStateDesc') ?: $frame->get('ChannelState'),
                        'caller_number' => $frame->get('CallerIDNum') ?: $frame->get('CallerIDnum'),
                        'caller_name' => $frame->get('CallerIDName'),
                        'connected_number' => $frame->get('ConnectedLineNum') ?: $frame->get('ConnectedLineNumber'),
                        'connected_name' => $frame->get('ConnectedLineName'),
                        'context' => $frame->get('Context'),
                        'exten' => $frame->get('Exten'),
                        'duration' => self::amiDurationSeconds($frame->get('Duration')),
                        'uniqueid' => $frame->get('Uniqueid') ?: $frame->get('UniqueID'),
                        'linkedid' => $frame->get('Linkedid') ?: $frame->get('LinkedID'),
                    ];
                }
                if (strcasecmp($event, 'CoreShowChannelsComplete') === 0
                    || strcasecmp($frame->get('Response'), 'Error') === 0) {
                    break;
                }
            }
            $socket->close();
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    private static function amiDurationSeconds(string $raw): int
    {
        $raw = trim($raw);
        if (preg_match('/^(\d+):(\d+):(\d+)$/', $raw, $m) === 1) {
            return ((int) $m[1] * 3600) + ((int) $m[2] * 60) + (int) $m[3];
        }

        return max(0, (int) $raw);
    }

    public function parkedCalls(): array
    {
        if (!$this->config->isConfigured() || $this->config->secret() === null) {
            return [];
        }
        try {
            $socket = $this->login(false);
            $actionId = 'parked-' . bin2hex(random_bytes(4));
            $socket->send([
                'Action' => 'ParkedCalls',
                'ActionID' => $actionId,
            ]);
            $out = [];
            $deadline = microtime(true) + 5.0;
            while (microtime(true) < $deadline) {
                $frame = $socket->readFrame(0.5);
                if ($frame === null) {
                    continue;
                }
                if ($frame->get('ActionID') !== '' && $frame->get('ActionID') !== $actionId) {
                    continue;
                }
                $event = $frame->eventName();
                if (strcasecmp($event, 'ParkedCall') === 0) {
                    $row = $this->parkedCallFromFrame($frame);
                    if ($row !== null) {
                        $out[] = $row;
                    }
                }
                if (strcasecmp($event, 'ParkedCallsComplete') === 0
                    || strcasecmp($frame->get('Response'), 'Error') === 0
                    || (strcasecmp($frame->get('Response'), 'Success') === 0
                        && str_contains(strtolower($frame->get('Message')), 'complete'))) {
                    break;
                }
            }
            $socket->close();

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array{
     *   lot: string,
     *   space: int,
     *   caller_number: string,
     *   caller_name: string,
     *   parker_number: string,
     *   duration: int,
     *   timeout: int
     * }|null
     */
    private function parkedCallFromFrame(AmiFrame $frame): ?array
    {
        $space = (int) ($frame->get('ParkingSpace') ?: $frame->get('Exten') ?: $frame->get('ParkingExten'));
        if ($space < 1) {
            return null;
        }

        return [
            'lot' => $frame->get('ParkingLot') ?: $frame->get('Parkinglot'),
            'space' => $space,
            'caller_number' => $frame->get('ParkeeCallerIDNum') ?: $frame->get('ParkeeConnectedLineNum'),
            'caller_name' => $frame->get('ParkeeCallerIDName') ?: $frame->get('ParkeeConnectedLineName'),
            'parker_number' => $frame->get('ParkerCallerIDNum')
                ?: $frame->get('ParkerConnectedLineNum')
                ?: $frame->get('From')
                ?: $frame->get('ParkerDialString'),
            'duration' => (int) ($frame->get('ParkingDuration') ?: $frame->get('Duration') ?: '0'),
            'timeout' => (int) ($frame->get('ParkingTimeout') ?: $frame->get('Timeout') ?: '0'),
        ];
    }

    private function amiYes(string $value): bool
    {
        $v = strtolower(trim($value));

        return $v === 'yes' || $v === 'true' || $v === '1';
    }

    private function login(bool $wantEvents): AmiSocket
    {
        $secret = $this->config->secret();
        if ($secret === null || $secret === '') {
            throw new RuntimeException('AMI secret not configured');
        }
        $socket = new AmiSocket($this->config->host(), $this->config->port());
        $socket->connect();
        $socket->send([
            'Action' => 'Login',
            'Username' => $this->config->username(),
            'Secret' => $secret,
            'Events' => $wantEvents ? 'on' : 'off',
        ]);
        $deadline = microtime(true) + 3.0;
        while (microtime(true) < $deadline) {
            $frame = $socket->readFrame(0.5);
            if ($frame === null) {
                continue;
            }
            if (strcasecmp($frame->get('Response'), 'Success') === 0) {
                return $socket;
            }
            if (strcasecmp($frame->get('Response'), 'Error') === 0) {
                $socket->close();
                throw new RuntimeException('AMI login failed: ' . $frame->get('Message'));
            }
        }
        $socket->close();
        throw new RuntimeException('AMI login timed out');
    }
}
