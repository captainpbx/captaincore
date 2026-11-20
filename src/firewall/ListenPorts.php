<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Firewall;

use CaptainPbx\CaptainCore\Media\TenantMediaPaths;

/**
 * Appliance listen ports for Captain Shield, nftables, sshd, nginx, and PJSIP.
 * Desired file: {CAPTAIN_DATADIR}/captainshield/desired/ports.json
 */
final class ListenPorts
{
    public const SSH = 22;
    public const HTTP = 80;
    public const HTTPS = 443;
    public const SIP_UDP = 5060;
    public const SIP_TCP = 5060;
    public const SIP_TLS = 5061;

    /** WAN-closed services - never selectable as listen/extra ports. */
    public const FORBIDDEN = [5038, 8088, 8089, 8091, 3306, 5432, 6379, 11211];

    public function __construct(private readonly TenantMediaPaths $paths)
    {
    }

    public function desiredPath(): string
    {
        return rtrim($this->paths->dataRoot(), '/') . '/captainshield/desired/ports.json';
    }

    /**
     * @return array{
     *   ssh: int,
     *   http: int,
     *   https: int,
     *   sip_udp: int,
     *   sip_tcp: int,
     *   sip_tls: int,
     *   extra: list<array{id: string, label: string, proto: string, port: int, group: string, bind: string}>
     * }
     */
    public function current(): array
    {
        $path = $this->desiredPath();
        if (!is_readable($path)) {
            return $this->defaults();
        }
        try {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->defaults();
        }
        if (!is_array($decoded)) {
            return $this->defaults();
        }
        try {
            return $this->normalize($decoded, false);
        } catch (\InvalidArgumentException) {
            return $this->defaults();
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{
     *   ssh: int,
     *   http: int,
     *   https: int,
     *   sip_udp: int,
     *   sip_tcp: int,
     *   sip_tls: int,
     *   extra: list<array{id: string, label: string, proto: string, port: int, group: string, bind: string}>
     * }
     */
    public function save(array $payload): array
    {
        $normalized = $this->normalize($payload, true);
        $this->write($normalized);

        return $normalized;
    }

    public function mergeSip(int $udp, int $tcp, int $tls): void
    {
        $current = $this->current();
        $current['sip_udp'] = $udp;
        $current['sip_tcp'] = $tcp;
        $current['sip_tls'] = $tls;
        $this->write($this->normalize($current, true));
    }

    public function ensureFile(): void
    {
        $path = $this->desiredPath();
        if (is_readable($path)) {
            return;
        }
        $this->write($this->defaults());
    }

    /**
     * Extra SIP binds for PJSIP transports (udp/tcp/tls).
     * `bind=none` extras are firewall-only and are omitted here.
     *
     * @return list<array{proto: string, port: int}>
     */
    public function extraSipBinds(): array
    {
        $out = [];
        foreach ($this->current()['extra'] as $row) {
            if ($row['group'] !== 'sip' || ($row['bind'] ?? 'service') !== 'service') {
                continue;
            }
            $out[] = ['proto' => $row['proto'] === 'tls' ? 'tls' : $row['proto'], 'port' => $row['port']];
        }

        return $out;
    }

    /**
     * @return array{admin: list<string>, sip: list<string>}
     */
    public function firewallLabels(): array
    {
        $p = $this->current();
        $admin = [
            'tcp/' . $p['ssh'] . ' SSH',
            'tcp/' . $p['http'] . ' HTTP',
            'tcp/' . $p['https'] . ' HTTPS',
        ];
        $sip = [
            'udp/' . $p['sip_udp'],
            'tcp/' . $p['sip_tcp'],
            'tcp/' . $p['sip_tls'] . ' TLS',
        ];
        foreach ($p['extra'] as $row) {
            $proto = $row['proto'] === 'tls' ? 'tcp' : $row['proto'];
            $label = $proto . '/' . $row['port'];
            if ($row['label'] !== '') {
                $label .= ' ' . $row['label'];
            }
            if ($row['group'] === 'sip') {
                $sip[] = $label;
            } else {
                $admin[] = $label;
            }
        }

        return ['admin' => $admin, 'sip' => $sip];
    }

    /**
     * @return array{
     *   ssh: int,
     *   http: int,
     *   https: int,
     *   sip_udp: int,
     *   sip_tcp: int,
     *   sip_tls: int,
     *   extra: list<array{id: string, label: string, proto: string, port: int, group: string, bind: string}>
     * }
     */
    public function defaults(): array
    {
        return [
            'ssh' => self::SSH,
            'http' => self::HTTP,
            'https' => self::HTTPS,
            'sip_udp' => self::SIP_UDP,
            'sip_tcp' => self::SIP_TCP,
            'sip_tls' => self::SIP_TLS,
            'extra' => [],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{
     *   ssh: int,
     *   http: int,
     *   https: int,
     *   sip_udp: int,
     *   sip_tcp: int,
     *   sip_tls: int,
     *   extra: list<array{id: string, label: string, proto: string, port: int, group: string, bind: string}>
     * }
     */
    private function normalize(array $payload, bool $strict): array
    {
        $ssh = $this->port($payload['ssh'] ?? self::SSH, 'ssh', $strict);
        $http = $this->port($payload['http'] ?? self::HTTP, 'http', $strict);
        $https = $this->port($payload['https'] ?? self::HTTPS, 'https', $strict);
        $sipUdp = $this->port($payload['sip_udp'] ?? self::SIP_UDP, 'sip_udp', $strict);
        $sipTcp = $this->port($payload['sip_tcp'] ?? self::SIP_TCP, 'sip_tcp', $strict);
        $sipTls = $this->port($payload['sip_tls'] ?? self::SIP_TLS, 'sip_tls', $strict);

        if ($ssh === $http || $ssh === $https || $http === $https) {
            throw new \InvalidArgumentException('SSH, HTTP, and HTTPS must use different TCP ports');
        }
        if ($sipTcp === $sipTls) {
            throw new \InvalidArgumentException('SIP TCP and SIP TLS must use different ports');
        }

        $taken = [];
        $this->take($taken, 'tcp', $ssh, 'SSH');
        $this->take($taken, 'tcp', $http, 'HTTP');
        $this->take($taken, 'tcp', $https, 'HTTPS');
        $this->take($taken, 'udp', $sipUdp, 'SIP UDP');
        $this->take($taken, 'tcp', $sipTcp, 'SIP TCP');
        $this->take($taken, 'tcp', $sipTls, 'SIP TLS');

        $extraIn = $payload['extra'] ?? [];
        if (!is_array($extraIn)) {
            throw new \InvalidArgumentException('extra must be a list');
        }
        if (count($extraIn) > 16) {
            throw new \InvalidArgumentException('At most 16 extra ports');
        }
        $extra = [];
        $seenId = [];
        foreach ($extraIn as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException('Each extra port must be an object');
            }
            $proto = strtolower(trim((string) ($row['proto'] ?? 'tcp')));
            if (!in_array($proto, ['tcp', 'udp', 'tls'], true)) {
                throw new \InvalidArgumentException('Extra port proto must be tcp, udp, or tls');
            }
            $group = strtolower(trim((string) ($row['group'] ?? 'admin')));
            if (!in_array($group, ['admin', 'sip'], true)) {
                throw new \InvalidArgumentException('Extra port group must be admin (UI/SSH whitelist) or sip');
            }
            $bind = strtolower(trim((string) ($row['bind'] ?? 'service')));
            if (!in_array($bind, ['service', 'none'], true)) {
                throw new \InvalidArgumentException('Extra port bind must be service or none (firewall only)');
            }
            $port = $this->port($row['port'] ?? 0, 'extra', $strict);
            $fwProto = $proto === 'tls' ? 'tcp' : $proto;
            $this->take($taken, $fwProto, $port, 'extra ' . $port);
            $label = $this->label((string) ($row['label'] ?? ''));
            $id = strtolower(trim((string) ($row['id'] ?? '')));
            if ($id === '' || preg_match('/^[a-z0-9]{6,16}$/', $id) !== 1) {
                $id = bin2hex(random_bytes(4));
            }
            if (isset($seenId[$id])) {
                $id = bin2hex(random_bytes(4));
            }
            $seenId[$id] = true;
            $extra[] = [
                'id' => $id,
                'label' => $label,
                'proto' => $proto,
                'port' => $port,
                'group' => $group,
                'bind' => $bind,
            ];
        }

        return [
            'ssh' => $ssh,
            'http' => $http,
            'https' => $https,
            'sip_udp' => $sipUdp,
            'sip_tcp' => $sipTcp,
            'sip_tls' => $sipTls,
            'extra' => $extra,
        ];
    }

    private function port(mixed $value, string $field, bool $strict): int
    {
        $port = (int) $value;
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('Invalid ' . $field . ' port');
        }
        if (in_array($port, self::FORBIDDEN, true)) {
            throw new \InvalidArgumentException(
                $strict
                    ? 'Port ' . $port . ' stays closed on the WAN (AMI, ARI, database, cache)'
                    : 'forbidden',
            );
        }

        return $port;
    }

    /**
     * @param array<string, true> $taken
     */
    private function take(array &$taken, string $proto, int $port, string $name): void
    {
        $key = $proto . ':' . $port;
        if (isset($taken[$key])) {
            throw new \InvalidArgumentException($name . ' collides with another listen port');
        }
        $taken[$key] = true;
    }

    private function label(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/[^\P{C}]+/u', '', $value) ?? '';
        $value = trim($value);
        if (strlen($value) > 40) {
            $value = substr($value, 0, 40);
        }

        return $value;
    }

    /**
     * @param array{
     *   ssh: int,
     *   http: int,
     *   https: int,
     *   sip_udp: int,
     *   sip_tcp: int,
     *   sip_tls: int,
     *   extra: list<array{id: string, label: string, proto: string, port: int, group: string, bind: string}>
     * } $ports
     */
    private function write(array $ports): void
    {
        $dir = dirname($this->desiredPath());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot write Captain Shield ports');
        }
        $json = json_encode($ports, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        if (@file_put_contents($this->desiredPath(), $json) === false) {
            throw new \RuntimeException('Cannot write Captain Shield ports');
        }
        @chmod($this->desiredPath(), 0664);
    }
}
