<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

final class FakeAmiClient implements AmiClient
{
    /** @var array<string, bool> */
    private array $registrations = [];

    /** @var array<string, array<string, mixed>> */
    public array $contacts = [];

    private bool $up = true;

    public function ping(): bool
    {
        return $this->up;
    }

    public function registrations(): array
    {
        return $this->registrations;
    }

    /** @var array<string, array{status: string, server_uri: string, client_uri: string, endpoint: string}> */
    public array $outboundRegistrationRows = [];

    public function outboundRegistrations(): ?array
    {
        return $this->outboundRegistrationRows;
    }

    public function setOutboundRegistration(string $id, string $status, string $serverUri = '', string $clientUri = '', string $endpoint = ''): void
    {
        $this->outboundRegistrationRows[$id] = [
            'status' => $status,
            'server_uri' => $serverUri,
            'client_uri' => $clientUri,
            'endpoint' => $endpoint,
        ];
    }

    public function endpointContacts(): array
    {
        return $this->contacts;
    }

    public function setUp(bool $up): void
    {
        $this->up = $up;
    }

    public function setRegistered(string $endpoint, bool $registered): void
    {
        $this->registrations[$endpoint] = $registered;
    }

    /** @var list<array{device: string, state: string}> */
    public array $deviceStates = [];

    public function setCustomDeviceState(string $device, string $state): void
    {
        $this->deviceStates[] = ['device' => $device, 'state' => $state];
    }

    /** @var array<string, string> family/key => value */
    public array $astDb = [];

    public function databasePut(string $family, string $key, string $value): void
    {
        $this->astDb[$family . '/' . $key] = $value;
    }

    public function databaseDel(string $family, string $key): void
    {
        unset($this->astDb[$family . '/' . $key]);
    }

    public int $reloadCalls = 0;

    public int $pjsipReloadCalls = 0;

    public int $pjsipModuleReloadCalls = 0;

    public int $dialplanReloadCalls = 0;

    /** @var list<array{type: string, id: string}> */
    public array $destroyedPjsip = [];

    public function destroyPjsipObjects(array $objects): void
    {
        foreach ($objects as $obj) {
            $type = strtolower(trim((string) ($obj['type'] ?? '')));
            $id = trim((string) ($obj['id'] ?? ''));
            if ($type === '' || $id === '') {
                continue;
            }
            $this->destroyedPjsip[] = ['type' => $type, 'id' => $id];
        }
    }

    /** @var list<array{mailbox: string, context: string, from: string, message_id: string, to: string}> */
    public array $voicemailMoves = [];

    public function moveVoicemail(string $mailbox, string $context, string $fromFolder, string $messageId, string $toFolder): void
    {
        $this->voicemailMoves[] = [
            'mailbox' => $mailbox,
            'context' => $context,
            'from' => $fromFolder,
            'message_id' => $messageId,
            'to' => $toFolder,
        ];
    }

    /** @var list<array{mailbox: string, context: string, folder: string, message_id: string}> */
    public array $voicemailRemovals = [];

    public function removeVoicemail(string $mailbox, string $context, string $folder, string $messageId): void
    {
        $this->voicemailRemovals[] = ['mailbox' => $mailbox, 'context' => $context, 'folder' => $folder, 'message_id' => $messageId];
    }

    public function reloadGeneratedConfig(bool $reloadPjsip = true, bool $reloadPjsipModule = false): void
    {
        ++$this->reloadCalls;
        ++$this->dialplanReloadCalls;
        if ($reloadPjsip) {
            ++$this->pjsipReloadCalls;
            if ($reloadPjsipModule) {
                ++$this->pjsipModuleReloadCalls;
            }
        }
    }

    /** @var list<string> */
    public array $outboundRegisterSends = [];

    public function sendOutboundRegisters(array $registrationIds): void
    {
        foreach ($registrationIds as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $this->outboundRegisterSends[] = $id;
            }
        }
    }

    public function runBatch(callable $work): void
    {
        $work();
    }

    public function reloadDialplan(): void
    {
        ++$this->dialplanReloadCalls;
    }

    /** @var list<array{action: string, fields: array<string, string>}> */
    public array $queueActions = [];

    public function queueAction(string $action, array $fields): bool
    {
        $this->queueActions[] = ['action' => $action, 'fields' => $fields];

        return true;
    }

    /** @var list<array{action: string, fields: array<string, string>}> */
    public array $conferenceActions = [];

    public function conferenceAction(string $action, array $fields): bool
    {
        $this->conferenceActions[] = ['action' => $action, 'fields' => $fields];

        return $this->up;
    }

    /** @var array<string, list<array{channel: string, caller_number: string, caller_name: string, admin: bool, muted: bool, talking: bool, uniqueid?: string}>> */
    public array $conferenceMembers = [];

    public function conferenceList(string $conference): array
    {
        return $this->conferenceMembers[$conference] ?? [];
    }

    /** @var array<string, string> */
    public array $endpointStates = [];

    /** The next read is the last one that still lists the phones. */
    public bool $loseEndpointsAfterRead = false;

    public function endpointStates(): array
    {
        if ($this->loseEndpointsAfterRead) {
            $states = $this->endpointStates;
            $this->endpointStates = [];

            return $states;
        }

        return $this->endpointStates;
    }

    public function setEndpointState(string $endpoint, string $state): void
    {
        $this->endpointStates[$endpoint] = $state;
    }

    /** @var list<array{channel: string, application: string, data?: string, callerid?: string, timeout?: int}> */
    public array $originates = [];

    public function originateApplication(array $fields): bool
    {
        $this->originates[] = $fields;

        return $this->up;
    }

    /** @var list<array<string, mixed>> */
    public array $dialplanOriginates = [];

    public function originateDialplan(array $fields): bool
    {
        $this->dialplanOriginates[] = $fields;

        return $this->up;
    }

    /** @var list<array{channel: string, context: string, exten: string, priority: string}> */
    public array $redirects = [];

    public function redirect(string $channel, string $context, string $exten, string $priority = '1'): bool
    {
        $this->redirects[] = [
            'channel' => $channel,
            'context' => $context,
            'exten' => $exten,
            'priority' => $priority,
        ];

        return $this->up;
    }

    /** @var list<array{channel: string, variable: string, value: string}> */
    public array $setVars = [];

    public function setVar(string $channel, string $variable, string $value): bool
    {
        $this->setVars[] = [
            'channel' => $channel,
            'variable' => $variable,
            'value' => $value,
        ];

        return $this->up;
    }

    /**
     * @var list<array{
     *   lot: string,
     *   space: int,
     *   caller_number: string,
     *   caller_name: string,
     *   parker_number: string,
     *   duration: int,
     *   timeout: int
     * }>
     */
    public array $parkedCallRows = [];

    public function parkedCalls(): array
    {
        return $this->parkedCallRows;
    }

    /**
     * @var list<array{
     *   channel: string,
     *   endpoint?: string|null,
     *   state?: string,
     *   caller_number?: string,
     *   caller_name?: string,
     *   connected_number?: string,
     *   connected_name?: string,
     *   context?: string,
     *   exten?: string,
     *   duration?: int,
     *   uniqueid?: string,
     *   linkedid?: string
     * }>
     */
    public array $coreChannels = [];

    public function coreShowChannels(): array
    {
        $out = [];
        foreach ($this->coreChannels as $row) {
            $channel = (string) ($row['channel'] ?? '');
            $out[] = [
                'channel' => $channel,
                'endpoint' => $row['endpoint'] ?? PjsipChannelName::endpoint($channel),
                'state' => (string) ($row['state'] ?? 'Up'),
                'caller_number' => (string) ($row['caller_number'] ?? ''),
                'caller_name' => (string) ($row['caller_name'] ?? ''),
                'connected_number' => (string) ($row['connected_number'] ?? ''),
                'connected_name' => (string) ($row['connected_name'] ?? ''),
                'context' => (string) ($row['context'] ?? ''),
                'exten' => (string) ($row['exten'] ?? ''),
                'duration' => (int) ($row['duration'] ?? 0),
                'uniqueid' => (string) ($row['uniqueid'] ?? ''),
                'linkedid' => (string) ($row['linkedid'] ?? $row['uniqueid'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @param list<array{
     *   lot?: string,
     *   space: int,
     *   caller_number?: string,
     *   caller_name?: string,
     *   parker_number?: string,
     *   duration?: int,
     *   timeout?: int
     * }> $rows
     */
    public function setParkedCalls(array $rows): void
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'lot' => (string) ($row['lot'] ?? ''),
                'space' => (int) ($row['space'] ?? 0),
                'caller_number' => (string) ($row['caller_number'] ?? ''),
                'caller_name' => (string) ($row['caller_name'] ?? ''),
                'parker_number' => (string) ($row['parker_number'] ?? ''),
                'duration' => (int) ($row['duration'] ?? 0),
                'timeout' => (int) ($row['timeout'] ?? 0),
            ];
        }
        $this->parkedCallRows = $out;
    }

    public function databaseTree(string $family): array
    {
        $out = [];
        $prefix = rtrim($family, '/') . '/';
        foreach ($this->astDb as $key => $value) {
            if (str_starts_with($key, $prefix)) {
                $out[substr($key, strlen($prefix))] = $value;
            }
        }

        return $out;
    }

    /** @var list<array{action: string, fields: array<string, string>}> */
    public array $actions = [];

    public function action(string $action, array $fields): bool
    {
        $this->actions[] = ['action' => $action, 'fields' => $fields];

        return $this->up;
    }
}
