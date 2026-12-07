<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\CaptainCore\Tenancy\TenantLookup;

/**
 * Maps AMI frames → DomainEvent. CEL stays on CelNormalizer; this handles
 * UserEvent, MessageWaiting, and in-call AMI (transfer, queue, park, conference).
 */
final class AmiEventNormalizer
{
    private const AMI_TYPES = [
        'blindtransfer' => 'call.blind_transfer',
        'attendedtransfer' => 'call.attended_transfer',
        'queuecallerjoin' => 'queue.fact.join',
        'queuecallerleave' => 'queue.fact.leave',
        'queuecallerabandon' => 'queue.fact.abandon',
        'agentcalled' => 'queue.fact.ring',
        'agentringnoanswer' => 'queue.fact.miss',
        'agentconnect' => 'queue.fact.connect',
        'agentcomplete' => 'queue.fact.complete',
        'agentdump' => 'queue.fact.dump',
        'queuememberadded' => 'queue.fact.member_add',
        'queuememberremoved' => 'queue.fact.member_remove',
        'queuememberpause' => 'queue.fact.member_pause',
        'confbridgejoin' => 'call.conference',
        'confbridgeleave' => 'call.conference_end',
        'confbridgestart' => 'conference.session.start',
        'confbridgeend' => 'conference.session.end',
        'parkedcall' => 'call.parked',
        'unparkedcall' => 'call.unparked',
        'parkedcallgiveup' => 'call.park_giveup',
        'parkedcalltimeout' => 'call.park_timeout',
        'originateresponse' => 'call.originate',
        'pickup' => 'call.pickup',
    ];

    private const CALL_STEP_KINDS = [
        'ringgroup' => 'call.ringgroup',
        'park' => 'call.parked',
        'unpark' => 'call.unparked',
        'page' => 'call.page',
        'intercom' => 'call.page',
        'busy' => 'call.busy',
        'call_waiting' => 'call.call_waiting',
        'cw' => 'call.call_waiting',
        'conference' => 'call.conference',
        'transfer' => 'call.transfer',
        'blind_transfer' => 'call.blind_transfer',
        'attended_transfer' => 'call.attended_transfer',
        'announcement' => 'call.prompt',
        'voicemail' => 'call.voicemail',
        'originate' => 'call.originate',
        'queue' => 'call.queue',
        'forward' => 'call.forwarded',
        'digit' => 'call.dtmf',
    ];

    public function __construct(
        private readonly TenantLookup $tenants,
    ) {
    }

    public function normalize(AmiEventRow $row): ?DomainEvent
    {
        $event = strtolower(trim($row->event));
        if ($event === 'messagewaiting') {
            return $this->messageWaiting($row);
        }
        if ($event === 'userevent') {
            return $this->userEvent($row);
        }

        return $this->telephony($row, $event);
    }

    private function userEvent(AmiEventRow $row): ?DomainEvent
    {
        $name = $this->header($row, 'UserEvent', 'userevent');
        if (strcasecmp($name, 'CaptainIvrStep') === 0) {
            return $this->ivrStep($row);
        }
        if (strcasecmp($name, 'CaptainCallStep') === 0) {
            return $this->callStep($row);
        }
        if (strcasecmp($name, 'CaptainFeatureCode') === 0) {
            return $this->featureCode($row);
        }
        if (strcasecmp($name, 'CaptainCallingPolicy') === 0) {
            return $this->callingPolicy($row);
        }
        if (strcasecmp($name, 'CaptainGreeting') === 0) {
            return $this->greeting($row);
        }
        if (strcasecmp($name, 'CaptainQueueOverflow') === 0) {
            return $this->queueOverflow($row);
        }
        if (strcasecmp($name, 'CaptainQos') === 0) {
            return $this->qos($row);
        }
        if (strcasecmp($name, 'CaptainOutreach') === 0) {
            return $this->outreach($row);
        }
        if (strcasecmp($name, 'CaptainApp') === 0) {
            return $this->app($row);
        }

        return null;
    }

    /**
     * Events from modules built on top of the phone system: UserEvent(CaptainApp,App: <module>,Stage: <stage>,
     * Tenant: <tenant id>, …). Becomes "app.<module>.<stage>" with every other header passed on (cleaned).
     * The tenant must be a real ULID stamped by the generated dialplan; anything else is ignored.
     */
    private function app(AmiEventRow $row): ?DomainEvent
    {
        $tenantId = $this->header($row, 'Tenant', 'tenant');
        $app = strtolower(trim($this->header($row, 'App', 'app')));
        $stage = strtolower(trim($this->header($row, 'Stage', 'stage')));
        if (!Ulid::isValid($tenantId)
            || preg_match('/^[a-z][a-z0-9-]{1,40}$/', $app) !== 1
            || preg_match('/^[a-z][a-z0-9_]{1,40}$/', $stage) !== 1) {
            return null;
        }
        $skip = ['event', 'userevent', 'app', 'stage', 'tenant', 'privilege', 'actionid'];
        $payload = [];
        foreach ($row->headers as $k => $v) {
            $key = strtolower((string) $k);
            if (in_array($key, $skip, true) || preg_match('/^[a-z][a-z0-9_]{0,40}$/', $key) !== 1) {
                continue;
            }
            $payload[$key] = substr(preg_replace('/[^\p{L}\p{N} _.:@#*+\/\-]/u', '', (string) $v) ?? '', 0, 160);
        }

        return new DomainEvent(
            id: Ulid::generate(),
            type: 'app.' . $app . '.' . $stage,
            tenantId: $tenantId,
            source: 'ami',
            celRowId: null,
            ts: $row->ts,
            payload: $payload,
        );
    }

    /**
     * Automated outbound call progress (reminders and similar). The dialplan stamps the tenant id and
     * the attempt id on every event; anything without both is ignored.
     */
    private function outreach(AmiEventRow $row): ?DomainEvent
    {
        $tenantId = $this->header($row, 'Tenant', 'tenant');
        $attempt = $this->header($row, 'Attempt', 'attempt');
        if (!Ulid::isValid($tenantId) || !Ulid::isValid($attempt)) {
            return null;
        }
        $stage = strtolower(trim($this->header($row, 'Stage', 'stage')));
        if (!in_array($stage, ['answered', 'result', 'hangup', 'dial'], true)) {
            return null;
        }
        $clean = static fn (string $v, int $max): string => substr(preg_replace('/[^A-Za-z0-9_.\-]/', '', $v) ?? '', 0, $max);

        return new DomainEvent(
            id: Ulid::generate(),
            type: 'outreach.' . $stage,
            tenantId: $tenantId,
            source: 'ami',
            celRowId: null,
            ts: $row->ts,
            payload: [
                'attempt_id' => $attempt,
                'result' => $clean($this->header($row, 'Result', 'result'), 32),
                'keys' => $clean($this->header($row, 'Keys', 'keys'), 32),
                'amd' => $clean($this->header($row, 'Amd', 'amd'), 16),
                'dial_status' => $clean($this->header($row, 'Status', 'status'), 32),
                'cause' => $clean($this->header($row, 'Cause', 'cause'), 16),
                'linkedid' => $clean($this->header($row, 'Linkedid', 'linkedid'), 80),
            ],
        );
    }

    private function greeting(AmiEventRow $row): ?DomainEvent
    {
        $tenantId = $this->header($row, 'Tenant', 'tenant');
        if ($tenantId === '' || !preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $tenantId)) {
            $tenantId = $this->resolveTenant($row) ?? '';
        }
        if ($tenantId === '') {
            return null;
        }
        $state = strtolower(trim($this->header($row, 'State', 'state')));
        if ($state !== 'failed') {
            return null;
        }
        $kind = strtolower(trim($this->header($row, 'Kind', 'kind')));
        if ($kind !== 'in' && $kind !== 'out') {
            $kind = '';
        }
        $clean = static fn (string $v, int $max): string => substr(preg_replace('/[^A-Za-z0-9_.\-]/', '', $v) ?? '', 0, $max);

        return new DomainEvent(
            id: Ulid::generate(),
            type: 'sounds.greeting',
            tenantId: $tenantId,
            source: 'ami',
            celRowId: null,
            ts: $row->ts,
            payload: [
                'state' => $state,
                'kind' => $kind,
                'linkedid' => $clean($this->header($row, 'Linkedid', 'linkedid'), 80),
            ],
        );
    }

    private function callingPolicy(AmiEventRow $row): ?DomainEvent
    {
        $tenantId = $this->header($row, 'Tenant', 'tenant');
        if ($tenantId === '' || !preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $tenantId)) {
            $tenantId = $this->resolveTenant($row) ?? '';
        }
        if ($tenantId === '') {
            return null;
        }
        $eventType = strtolower(trim($this->header($row, 'Event', 'event')));
        if ($eventType === '' || preg_match('/^[a-z][a-z0-9_]*$/', $eventType) !== 1) {
            return null;
        }

        return new DomainEvent(
            id: Ulid::generate(),
            type: 'callingpolicy.event',
            tenantId: $tenantId,
            source: 'ami',
            celRowId: null,
            ts: $row->ts,
            payload: [
                'ami_event_id' => $row->id,
                'event_type' => $eventType,
                'caller_ext' => $this->header($row, 'Caller', 'caller'),
                'peer_or_dialed' => $this->header($row, 'Peer', 'peer'),
                'policy_id' => $this->header($row, 'Policy', 'policy'),
            ],
        );
    }

    private function queueOverflow(AmiEventRow $row): ?DomainEvent
    {
        $reason = strtolower(trim($this->header($row, 'Reason', 'reason')));
        $type = match ($reason) {
            'timeout' => 'queue.fact.timeout',
            'full' => 'queue.fact.full',
            'empty' => 'queue.fact.empty',
            'key' => 'queue.fact.key',
            default => '',
        };
        if ($type === '') {
            return null;
        }
        $tenantId = $this->resolveTenant($row);
        if ($tenantId === null) {
            return null;
        }
        $unique = $this->header($row, 'Uniqueid', 'UniqueID', 'uniqueid');
        $linked = $this->header($row, 'Linkedid', 'LinkedID', 'linkedid') ?: $unique;

        return $this->callEvent($row, $type, $tenantId, [
            'uniqueid' => $unique,
            'linkedid' => $linked,
            'cid_num' => $this->header($row, 'Caller', 'CallerIDNum', 'CallerIDnum'),
            'queue' => $this->header($row, 'Queue', 'queue'),
            'eventtype' => 'QUEUEOVERFLOW',
            'reason' => $reason,
            'holdtime' => $this->header($row, 'HoldTime', 'holdtime'),
        ]        );
    }

    private function qos(AmiEventRow $row): ?DomainEvent
    {
        $tenantId = $this->resolveTenant($row);
        if ($tenantId === null) {
            return null;
        }
        $unique = $this->header($row, 'Uniqueid', 'UniqueID', 'uniqueid');
        $linked = $this->header($row, 'Linkedid', 'LinkedID', 'linkedid') ?: $unique;
        if ($linked === '') {
            return null;
        }

        return $this->callEvent($row, 'call.qos', $tenantId, [
            'uniqueid' => $unique,
            'linkedid' => $linked,
            'channel' => $this->header($row, 'Channel', 'channel'),
            'eventtype' => 'QOS',
            'mos' => $this->header($row, 'Mos', 'MOS', 'mos'),
            'jitter' => $this->header($row, 'Jitter', 'jitter'),
            'lost' => $this->header($row, 'Lost', 'lost'),
            'rx' => $this->header($row, 'Rx', 'rx', 'Rxcount'),
            'rtt' => $this->header($row, 'Rtt', 'RTT', 'rtt'),
        ]);
    }

    private function featureCode(AmiEventRow $row): ?DomainEvent
    {
        $tenantId = $this->resolveTenant($row);
        if ($tenantId === null) {
            return null;
        }
        $action = strtolower(trim($this->header($row, 'Code', 'code', 'Action', 'action')));
        if ($action === '' || preg_match('/^[a-z][a-z0-9_]*$/', $action) !== 1) {
            return null;
        }
        // UserEvent Exten is CALLERID(num); channel Exten may be *47 and must not win.
        $exten = $this->header($row, 'Exten', 'exten');
        if ($exten === '' || preg_match('/^[0-9]{2,8}$/', $exten) !== 1) {
            $exten = $this->header($row, 'CallerIDNum', 'CallerIDnum', 'cid_num');
        }

        return new DomainEvent(
            id: Ulid::generate(),
            type: 'feature.code',
            tenantId: $tenantId,
            source: 'ami',
            celRowId: null,
            ts: $row->ts,
            payload: [
                'ami_event_id' => $row->id,
                'action' => $action,
                'exten' => $exten,
                'dest' => $this->header($row, 'Dest', 'dest'),
                'profile' => $this->header($row, 'Profile', 'profile'),
                'tenant_slug' => $this->header($row, 'Tenant', 'tenant'),
            ],
        );
    }

    private function callStep(AmiEventRow $row): ?DomainEvent
    {
        $kind = strtolower($this->header($row, 'Kind', 'kind'));
        $type = self::CALL_STEP_KINDS[$kind] ?? '';
        if ($type === '' && preg_match('/^[a-z][a-z0-9_]*$/', $kind) === 1) {
            $type = 'call.' . $kind;
        }
        if ($type === '') {
            $type = 'call.user';
        }
        $tenantId = $this->resolveTenant($row);
        if ($tenantId === null) {
            return null;
        }
        $unique = $this->header($row, 'Uniqueid', 'UniqueID', 'uniqueid');
        $linked = $this->header($row, 'Linkedid', 'LinkedID', 'linkedid') ?: $unique;
        $exten = $this->header($row, 'Exten', 'Extension', 'exten');
        $name = $this->header($row, 'Name', 'name');

        $slug = $this->header($row, 'Tenant', 'tenant');
        $conference = ($kind === 'conference' && $slug !== '' && $exten !== '')
            ? 'conf-' . $slug . '-' . $exten
            : '';

        return $this->callEvent($row, $type, $tenantId, [
            'uniqueid' => $unique,
            'linkedid' => $linked,
            'cid_num' => $this->header($row, 'Caller', 'CallerIDNum', 'CallerIDnum'),
            'exten' => $exten,
            'name' => $name,
            'kind' => $kind,
            'conference' => $conference,
            'eventtype' => 'USEREVENT',
            'transfer_exten' => $type === 'call.blind_transfer' || $type === 'call.attended_transfer' || $type === 'call.transfer'
                ? $exten
                : '',
        ]);
    }

    private function telephony(AmiEventRow $row, string $event): ?DomainEvent
    {
        $type = self::AMI_TYPES[$event] ?? null;
        if ($type === null) {
            return null;
        }
        $tenantId = $this->resolveTenant($row);
        if ($tenantId === null) {
            return null;
        }
        $unique = $this->header($row, 'Uniqueid', 'UniqueID', 'TransfererUniqueid', 'TransfereeUniqueid', 'uniqueid');
        $linked = $this->header($row, 'Linkedid', 'LinkedID', 'linkedid') ?: $unique;
        $exten = $this->header($row, 'Extension', 'Exten', 'ParkingSpace', 'exten');
        $cid = $this->header($row, 'CallerIDNum', 'CallerIDnum', 'ParkeeCallerIDNum', 'cid_num');
        $cidName = $this->header($row, 'CallerIDName', 'CallerIDname', 'ParkeeCallerIDName', 'cid_name');
        // Prefer member Interface; DestChannel is often a nested Local/PJSIP leg.
        $interface = $event === 'agentconnect'
            ? $this->header($row, 'Interface', 'Member', 'DestChannel', 'interface')
            : $this->header($row, 'Interface', 'interface', 'DestChannel');
        // AgentConnect CallerIDNum is often the agent Local leg or unknown/<unknown>;
        // real external party is ConnectedLineNum / DestCallerIDNum.
        if ($event === 'agentconnect') {
            $agentNum = $this->agentNumberFromInterface($interface);
            // DestConnectedLineNum is the far party on the agent Local; ConnectedLineNum
            // is often the agent extension itself after bridge.
            $alt = $this->header($row, 'DestConnectedLineNum', 'ConnectedLineNum', 'DestCallerIDNum');
            if ($this->isPlaceholderCid($cid, $agentNum) && !$this->isPlaceholderCid($alt, $agentNum)) {
                $cid = $alt;
            } elseif ($this->isPlaceholderCid($cid, $agentNum)) {
                // Clear so foldLive can recover from waiting / known_callers / ring offers.
                $cid = '';
            }
        }

        return $this->callEvent($row, $type, $tenantId, [
            'uniqueid' => $unique,
            'linkedid' => $linked,
            'cid_num' => $cid,
            'cid_name' => $cidName,
            'exten' => $exten,
            'channel' => $this->header($row, 'Channel', 'TransfererChannel', 'ParkeeChannel', 'CallerChannel'),
            'eventtype' => strtoupper($event),
            'context' => $this->header($row, 'Context', 'context'),
            'queue' => $this->header($row, 'Queue', 'queue'),
            'interface' => $interface,
            'member' => $this->header($row, 'MemberName', 'Member', 'membername'),
            'holdtime' => $this->header($row, 'HoldTime', 'holdtime'),
            'talktime' => $this->header($row, 'TalkTime', 'talktime'),
            'position' => $this->header($row, 'Position', 'position'),
            'reason' => $this->header($row, 'PausedReason', 'Reason', 'reason'),
            'paused_reason' => $this->header($row, 'PausedReason', 'paused_reason'),
            'ringtime' => $this->header($row, 'RingTime', 'ringtime'),
            'conference' => $this->header($row, 'Conference', 'BridgeUniqueid', 'conference'),
            'parking_lot' => $this->header($row, 'ParkingLot', 'parkinglot'),
            'parking_space' => $this->header($row, 'ParkingSpace', 'parkingspace'),
            'transfer_exten' => $exten,
            'peer' => $this->header($row, 'TransfereeChannel', 'ConnectedLineNum', 'RetrieverChannel', 'peer'),
            'retriever' => $this->header($row, 'RetrieverCallerIDNum', 'RetrieverChannel', 'retriever'),
            'dest_linkedid' => $this->header(
                $row,
                'TransfereeLinkedid',
                'TransferTargetLinkedid',
                'SecondTransfererLinkedid',
                'dest_linkedid',
            ),
            'dest_uniqueid' => $this->header($row, 'DestUniqueid', 'DestUniqueID', 'dest_uniqueid'),
            'paused' => $this->header($row, 'Paused', 'paused'),
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function callEvent(AmiEventRow $row, string $type, string $tenantId, array $payload): DomainEvent
    {
        return new DomainEvent(
            id: Ulid::generate(),
            type: $type,
            tenantId: $tenantId,
            source: 'ami',
            celRowId: null,
            ts: $row->ts,
            payload: $payload + ['ami_event_id' => $row->id],
        );
    }

    private function ivrStep(AmiEventRow $row): ?DomainEvent
    {
        $named = $this->header($row, 'Flow', 'flow_id') !== '' && $this->header($row, 'Tenant', 'tenant_slug') !== '';
        if ($named) {
            $slug = $this->header($row, 'Tenant', 'tenant_slug');
            $tenantId = $this->tenantIdForHint($slug);
            if ($tenantId === null) {
                return null;
            }
            $unique = $this->header($row, 'Uniqueid', 'UniqueID', 'uniqueid');
            $linked = $this->header($row, 'Linkedid', 'LinkedID', 'linkedid') ?: $unique;

            return $this->ivrDomainEvent($row, $tenantId, $slug, [
                'flow_id' => $this->header($row, 'Flow', 'flow_id'),
                'flow_version' => $this->header($row, 'Version', 'flow_version'),
                'session_id' => $this->header($row, 'Session', 'session_id') ?: $unique,
                'seq' => (int) $this->header($row, 'Seq', 'seq'),
                'node_id' => $this->header($row, 'Node', 'node_id'),
                'node_kind' => $this->header($row, 'Kind', 'node_kind'),
                'node_label' => $this->header($row, 'Label', 'node_label'),
                'outcome' => $this->header($row, 'Outcome', 'outcome'),
                'input' => $this->header($row, 'Input', 'input'),
                'uniqueid' => $unique,
                'linkedid' => $linked,
            ]);
        }

        $parts = null;
        foreach ($row->headers as $value) {
            if (str_contains((string) $value, '|') && substr_count((string) $value, '|') >= 9) {
                $parts = explode('|', (string) $value);
                break;
            }
        }
        if ($parts === null || count($parts) < 10) {
            return null;
        }
        $slug = trim($parts[0]);
        $tenantId = $this->tenantIdForHint($slug);
        if ($tenantId === null) {
            return null;
        }

        return $this->ivrDomainEvent($row, $tenantId, $slug, [
            'flow_id' => trim($parts[1] ?? ''),
            'flow_version' => trim($parts[2] ?? ''),
            'session_id' => trim($parts[3] ?? ''),
            'seq' => (int) ($parts[4] ?? 0),
            'node_id' => trim($parts[5] ?? ''),
            'node_kind' => trim($parts[6] ?? ''),
            'node_label' => trim($parts[7] ?? ''),
            'outcome' => trim($parts[8] ?? ''),
            'input' => trim($parts[9] ?? ''),
            'uniqueid' => trim($parts[10] ?? ''),
            'linkedid' => trim($parts[11] ?? ''),
        ]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function ivrDomainEvent(AmiEventRow $row, string $tenantId, string $slug, array $fields): DomainEvent
    {
        return new DomainEvent(
            id: Ulid::generate(),
            type: 'ivr.path_step',
            tenantId: $tenantId,
            source: 'ami',
            celRowId: null,
            ts: $row->ts,
            payload: [
                'ami_event_id' => $row->id,
                'tenant_id' => $tenantId,
                'tenant_slug' => $slug,
                'flow_id' => (string) ($fields['flow_id'] ?? ''),
                'flow_version' => (string) ($fields['flow_version'] ?? ''),
                'session_id' => (string) ($fields['session_id'] ?? ''),
                'seq' => (int) ($fields['seq'] ?? 0),
                'node_id' => (string) ($fields['node_id'] ?? ''),
                'node_kind' => (string) ($fields['node_kind'] ?? ''),
                'node_label' => (string) ($fields['node_label'] ?? ''),
                'outcome' => (string) ($fields['outcome'] ?? ''),
                'input' => (string) ($fields['input'] ?? ''),
                'uniqueid' => (string) ($fields['uniqueid'] ?? ''),
                'linkedid' => (string) ($fields['linkedid'] ?? ''),
            ],
        );
    }

    private function messageWaiting(AmiEventRow $row): ?DomainEvent
    {
        $mailbox = $this->header($row, 'Mailbox', 'mailbox');
        if ($mailbox === '' || !str_contains($mailbox, '@')) {
            return null;
        }
        [$number, $context] = array_pad(explode('@', $mailbox, 2), 2, '');
        $number = trim($number);
        $context = trim($context);
        if ($number === '' || $context === '' || !str_starts_with($context, 'vm-')) {
            return null;
        }
        $slug = substr($context, 3);
        $tenantId = $this->tenantIdForHint($slug);
        if ($tenantId === null) {
            return null;
        }

        return new DomainEvent(
            id: Ulid::generate(),
            type: 'voicemail.message_waiting',
            tenantId: $tenantId,
            source: 'ami',
            celRowId: null,
            ts: $row->ts,
            payload: [
                'ami_event_id' => $row->id,
                'mailbox' => $mailbox,
                'number' => $number,
                'context' => $context,
                'tenant_slug' => $slug,
                'waiting' => strtolower($this->header($row, 'Waiting', 'waiting')),
                'new' => (int) $this->header($row, 'New', 'new'),
                'old' => (int) $this->header($row, 'Old', 'old'),
            ],
        );
    }

    private function resolveTenant(AmiEventRow $row): ?string
    {
        foreach (['AccountCode', 'accountcode', 'TenantId', 'TenantID', 'Tenant'] as $key) {
            $value = $this->header($row, $key);
            if ($value !== '' && Ulid::isValid($value)) {
                return $value;
            }
        }
        $hints = [
            $this->header($row, 'Tenant', 'tenant_slug'),
            $this->slugFromQueueName($this->header($row, 'Queue', 'queue')),
            CelNormalizer::slugFromConference($this->header($row, 'Conference', 'conference')),
            CelNormalizer::slugFromContext($this->header($row, 'Context', 'context')),
            CelNormalizer::domainFromChannel($this->header($row, 'Channel', 'TransfererChannel', 'ParkeeChannel')),
            CelNormalizer::sipFromUserfield($this->header($row, 'Userfield', 'UserField', 'userfield')),
        ];
        $mailbox = $this->header($row, 'Mailbox', 'mailbox');
        if (str_contains($mailbox, '@vm-')) {
            $hints[] = substr((string) strstr($mailbox, '@vm-'), 4);
        }
        foreach ($hints as $hint) {
            $id = $this->tenantIdForHint($hint);
            if ($id !== null) {
                return $id;
            }
        }

        return null;
    }

    /** Queue names are `{tenantSlug}-{number}` so facts stamp the tenant without a database lookup per digit. */
    private function slugFromQueueName(string $queue): string
    {
        $queue = trim($queue);
        if ($queue === '' || preg_match('/^(.+)-(\d{2,8})$/', $queue, $m) !== 1) {
            return '';
        }

        return $m[1];
    }

    private function tenantIdForHint(string $hint): ?string
    {
        $hint = trim($hint);
        if ($hint === '') {
            return null;
        }
        if (Ulid::isValid($hint)) {
            return $hint;
        }
        $id = $this->tenants->idBySlugOrDomain($hint);
        if (is_string($id) && Ulid::isValid($id)) {
            return $id;
        }
        foreach ($this->tenants->activeTenants() as $tenant) {
            if (strcasecmp((string) ($tenant['slug'] ?? ''), $hint) === 0) {
                $found = (string) ($tenant['id'] ?? '');

                return Ulid::isValid($found) ? $found : null;
            }
        }

        return null;
    }

    private function header(AmiEventRow $row, string ...$keys): string
    {
        foreach ($keys as $k) {
            if (isset($row->headers[$k]) && $row->headers[$k] !== '') {
                return (string) $row->headers[$k];
            }
            foreach ($row->headers as $hk => $hv) {
                if (strcasecmp((string) $hk, $k) === 0 && $hv !== '') {
                    return (string) $hv;
                }
            }
        }

        return '';
    }

    /** Local/1001@tenant-queue-agent/n and PJSIP/1001-… → 1001. */
    private function agentNumberFromInterface(string $iface): string
    {
        $iface = trim($iface);
        if ($iface === '') {
            return '';
        }
        if (preg_match('#^Local/([0-9]{2,8})@#i', $iface, $m) === 1) {
            return $m[1];
        }
        if (preg_match('#^PJSIP/([0-9]{2,8})(?:[-@/;]|$)#i', $iface, $m) === 1) {
            return $m[1];
        }

        return '';
    }

    /** Empty, unknown placeholders, or CID that is actually the agent extension. */
    private function isPlaceholderCid(string $cid, string $agentNum = ''): bool
    {
        $cid = trim($cid);
        if ($cid === '') {
            return true;
        }
        $lower = strtolower($cid);
        if (in_array($lower, ['unknown', '<unknown>', 'anonymous', '<anonymous>'], true)) {
            return true;
        }

        return $agentNum !== '' && $cid === $agentNum;
    }
}
