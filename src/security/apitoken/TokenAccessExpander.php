<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security\ApiToken;

/**
 * Expands fine-grained resource access (none|read|write|admin) into RoleCatalog permission keys.
 */
final class TokenAccessExpander
{
    public const LEVELS = ['none', 'read', 'write', 'admin'];

    /**
     * resource => [read => [...], write => [...], admin => [...]]
     * write includes read; admin includes write+read when expanding.
     *
     * @var array<string, array{label: string, read: list<string>, write: list<string>, admin: list<string>}>
     */
    private const CATALOG = [
        'users' => [
            'label' => 'People',
            'read' => ['users.read'],
            'write' => ['users.write'],
            'admin' => ['users.role.assign', 'users.roles.write'],
        ],
        'groups' => [
            'label' => 'Teams',
            'read' => ['groups.read'],
            'write' => ['groups.write'],
            'admin' => [],
        ],
        'extensions' => [
            'label' => 'Extensions',
            'read' => ['extensions.read'],
            'write' => ['extensions.write'],
            'admin' => [],
        ],
        'devices' => [
            'label' => 'Devices',
            'read' => ['devices.read'],
            'write' => ['devices.write'],
            'admin' => ['devices.secret.rotate'],
        ],
        'trunks' => [
            'label' => 'Trunks',
            'read' => ['trunks.read'],
            'write' => ['trunks.write'],
            'admin' => [],
        ],
        'inbound' => [
            'label' => 'Inbound routes',
            'read' => ['inbound.read'],
            'write' => ['inbound.write'],
            'admin' => [],
        ],
        'outbound' => [
            'label' => 'Outbound routes',
            'read' => ['outbound.read'],
            'write' => ['outbound.write'],
            'admin' => [],
        ],
        'callingpolicy' => [
            'label' => 'Calling Policy',
            'read' => ['callingpolicy.read', 'callingpolicy.reports.read'],
            'write' => ['callingpolicy.write'],
            'admin' => ['callingpolicy.reports.export'],
        ],
        'businesshours' => [
            'label' => 'Business Hours',
            'read' => ['businesshours.read'],
            'write' => ['businesshours.write'],
            'admin' => [],
        ],
        'ivr' => [
            'label' => 'IVR',
            'read' => ['ivr.read', 'ivr.reports'],
            'write' => ['ivr.write'],
            'admin' => ['ivr.admin'],
        ],
        'voicemail' => [
            'label' => 'Voicemail',
            'read' => [
                'voicemail.messages.read',
                'voicemail.mailboxes.read',
                'voicemail.templates.read',
            ],
            'write' => [
                'voicemail.messages.write',
                'voicemail.mailboxes.write',
                'voicemail.templates.write',
            ],
            'admin' => ['voicemail.admin'],
        ],
        'prompts' => [
            'label' => 'Prompts',
            'read' => ['prompts.read'],
            'write' => ['prompts.write'],
            'admin' => ['prompts.admin'],
        ],
        'announcements' => [
            'label' => 'Announcements',
            'read' => ['announcements.read'],
            'write' => ['announcements.write'],
            'admin' => [],
        ],
        'moh' => [
            'label' => 'Music on hold',
            'read' => ['moh.read'],
            'write' => ['moh.write'],
            'admin' => [],
        ],
        'sounds' => [
            'label' => 'Sounds',
            'read' => ['sounds.read'],
            'write' => [],
            'admin' => ['sounds.admin'],
        ],
        'recordings' => [
            'label' => 'Call recordings',
            'read' => ['recordings.read'],
            'write' => ['recordings.write'],
            'admin' => ['recordings.admin'],
        ],
        'logs' => [
            'label' => 'Logs',
            'read' => ['logs.read'],
            'write' => [],
            'admin' => ['logs.platform', 'logs.admin'],
        ],
        'ringgroups' => [
            'label' => 'Ring groups',
            'read' => ['ringgroups.read'],
            'write' => ['ringgroups.write'],
            'admin' => [],
        ],
        'parking' => [
            'label' => 'Parking',
            'read' => ['parking.read'],
            'write' => ['parking.write'],
            'admin' => [],
        ],
        'conferences' => [
            'label' => 'Conferences',
            'read' => ['conferences.read'],
            'write' => ['conferences.write'],
            'admin' => [],
        ],
        'paging' => [
            'label' => 'Paging',
            'read' => ['paging.read'],
            'write' => ['paging.write'],
            'admin' => [],
        ],
        'connect_events' => [
            'label' => 'Connect: call events',
            'read' => ['captainconnect.events'],
            'write' => [],
            'admin' => [],
        ],
        'connect_calls' => [
            'label' => 'Connect: control calls',
            'read' => [],
            'write' => ['captainconnect.calls'],
            'admin' => [],
        ],
        'connect_lookup' => [
            'label' => 'Connect: look up callers',
            'read' => ['captainconnect.lookup'],
            'write' => [],
            'admin' => [],
        ],
        'connect_audio' => [
            'label' => 'Connect: live call audio',
            'read' => ['captainconnect.listen'],
            'write' => ['captainconnect.talk'],
            'admin' => [],
        ],
        'cdr' => [
            'label' => 'Call Analytics',
            'read' => ['cdr.read', 'cdr.reports.read'],
            'write' => [],
            'admin' => ['cdr.export'],
        ],
        'audit' => [
            'label' => 'Captain Audit',
            'read' => ['audit.read'],
            'write' => [],
            'admin' => [],
        ],
        'systemwatch' => [
            'label' => 'SystemWatch',
            'read' => ['systemwatch.read'],
            'write' => [],
            'admin' => [],
        ],
        'endpointwatch' => [
            'label' => 'EndpointWatch',
            'read' => ['endpointwatch.read'],
            'write' => ['endpointwatch.write'],
            'admin' => ['endpointwatch.admin'],
        ],
        'asterisk_apply' => [
            'label' => 'Apply dialplan / PJSIP',
            'read' => [],
            'write' => [],
            'admin' => ['asterisk.config.apply'],
        ],
        'api_tokens' => [
            'label' => 'API tokens',
            'read' => ['api.tokens.read'],
            'write' => ['api.tokens.write'],
            'admin' => [],
        ],
    ];

    /**
     * @return list<array{id: string, label: string, levels: list<string>}>
     */
    public function catalog(): array
    {
        $out = [];
        foreach (self::CATALOG as $id => $row) {
            $levels = ['none'];
            if ($row['read'] !== []) {
                $levels[] = 'read';
            }
            if ($row['write'] !== [] || $row['read'] !== []) {
                // write still offered when only read exists? only if write perms exist
                if ($row['write'] !== []) {
                    $levels[] = 'write';
                }
            }
            if ($row['admin'] !== []) {
                $levels[] = 'admin';
            }
            $out[] = [
                'id' => $id,
                'label' => $row['label'],
                'levels' => $levels,
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $access resource => level
     * @return array{access: array<string, string>, permissions: list<string>}
     */
    public function expand(array $access): array
    {
        $clean = [];
        $perms = [];
        foreach (self::CATALOG as $resource => $def) {
            $level = strtolower(trim((string) ($access[$resource] ?? 'none')));
            if (!in_array($level, self::LEVELS, true)) {
                $level = 'none';
            }
            if ($level === 'none') {
                continue;
            }
            // Downgrade to highest available for this resource.
            if ($level === 'admin' && $def['admin'] === [] && $def['write'] !== []) {
                $level = 'write';
            }
            if ($level === 'admin' && $def['admin'] === [] && $def['write'] === []) {
                $level = $def['read'] !== [] ? 'read' : 'none';
            }
            if ($level === 'write' && $def['write'] === []) {
                $level = $def['read'] !== [] ? 'read' : 'none';
            }
            if ($level === 'none') {
                continue;
            }
            $clean[$resource] = $level;
            if (in_array($level, ['read', 'write', 'admin'], true)) {
                foreach ($def['read'] as $p) {
                    $perms[] = $p;
                }
            }
            if (in_array($level, ['write', 'admin'], true)) {
                foreach ($def['write'] as $p) {
                    $perms[] = $p;
                }
            }
            if ($level === 'admin') {
                foreach ($def['admin'] as $p) {
                    $perms[] = $p;
                }
            }
        }
        $perms = array_values(array_unique($perms));
        sort($perms);

        return ['access' => $clean, 'permissions' => $perms];
    }

    /**
     * @param list<string> $holderPermissions
     * @param array<string, string> $access
     */
    public function assertWithinCeiling(array $access, array $holderPermissions): void
    {
        $expanded = $this->expand($access)['permissions'];
        $have = array_fill_keys($holderPermissions, true);
        foreach ($expanded as $permission) {
            if (!isset($have[$permission])) {
                throw new \CaptainPbx\CaptainCore\Database\Validation\ValidationException([
                    'access' => ['exceeds_creator_permissions:' . $permission],
                ]);
            }
        }
    }

    /**
     * @param array<string, string> $access
     */
    public function summary(array $access): string
    {
        $parts = [];
        foreach ($this->expand($access)['access'] as $resource => $level) {
            $label = self::CATALOG[$resource]['label'] ?? $resource;
            $parts[] = $label . ': ' . match ($level) {
                'read' => 'Read-only',
                'write' => 'Read and write',
                'admin' => 'Admin',
                default => $level,
            };
        }

        return $parts === [] ? 'No access granted' : implode(' · ', $parts);
    }
}
