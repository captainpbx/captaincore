<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

interface AmiClient
{
    public function ping(): bool;

    /**
     * @return array<string, bool> endpoint id => registered
     */
    public function registrations(): array;

    /**
     * Outbound PJSIP REGISTER objects. Key is the registration object id (…-reg).
     * Null means AMI did not answer (keep last known). Empty array means none loaded.
     *
     * @return array<string, array{status: string, server_uri: string, client_uri: string, endpoint: string}>|null
     */
    public function outboundRegistrations(): ?array;

    /**
     * Richer PJSIP contact detail when available (IP, RTT, UA). Empty until AMI contact parse is wired.
     *
     * @return array<string, array<string, mixed>> endpoint id => contact payload
     */
    public function endpointContacts(): array;

    /** Set Custom DeviceState via AMI (e.g. Custom:captain-pres-acme-1001 → NOT_INUSE). */
    public function setCustomDeviceState(string $device, string $state): void;

    /**
     * AstDB write (family/key). Used for live CFA / business-hours override.
     * Best-effort: missing AMI must not fail the caller.
     */
    public function databasePut(string $family, string $key, string $value): void;

    /**
     * AstDB delete (family/key). Best-effort.
     */
    public function databaseDel(string $family, string $key): void;

    /**
     * Every AstDB entry under a family (e.g. "EC/acme"), keyed by the key below that family.
     * Empty when AMI is not reachable.
     *
     * @return array<string, string>
     */
    public function databaseTree(string $family): array;

    /**
     * Best-effort app_queue membership action on the action AMI socket (never the event socket).
     * Allowed: QueueAdd, QueueRemove, QueuePause, QueuePenalty, QueueChangePriorityCaller.
     * Returns false if AMI is down.
     *
     * @param array<string, string> $fields
     */
    public function queueAction(string $action, array $fields): bool;

    /**
     * Best-effort ConfBridge action on the action AMI socket (never the event socket).
     * Allowed: ConfbridgeMute, ConfbridgeUnmute, ConfbridgeKick, ConfbridgeLock, ConfbridgeUnlock.
     *
     * @param array<string, string> $fields
     */
    public function conferenceAction(string $action, array $fields): bool;

    /**
     * Members currently in a ConfBridge (Action: ConfbridgeList). Empty if AMI is down.
     *
     * @return list<array{channel: string, caller_number: string, caller_name: string, admin: bool, muted: bool, talking: bool, uniqueid?: string}>
     */
    public function conferenceList(string $conference): array;

    /**
     * DeviceState per PJSIP endpoint (not inuse / in use / busy / ringing / unavailable).
     *
     * @return array<string, string> endpoint id => state
     */
    public function endpointStates(): array;

    /**
     * Originate a channel into an Asterisk application (ChanSpy, Playback, …). Action socket only.
     *
     * @param array{channel: string, application: string, data?: string, callerid?: string, timeout?: int} $fields
     */
    public function originateApplication(array $fields): bool;

    /**
     * Originate a channel into a dialplan context (async, action socket only). Variables are passed as
     * channel variables; prefix a name with "__" to make it follow the call through Local channels.
     *
     * @param array{channel: string, context: string, exten: string, priority?: string, callerid?: string,
     *              timeout?: int, action_id?: string, account?: string, variables?: array<string, string>} $fields
     */
    public function originateDialplan(array $fields): bool;

    /**
     * Redirect a live channel into dialplan (action socket only). Used for queue priority reorder / force-assign.
     */
    public function redirect(string $channel, string $context, string $exten, string $priority = '1'): bool;

    /**
     * One AMI action that answers Success or Error (Hangup, MixMonitor, PlayDTMF, Park …). Used by
     * product services only; never exposed to outside callers.
     *
     * @param array<string, string> $fields
     */
    public function action(string $action, array $fields): bool;

    /**
     * Set a channel variable (action socket only). Best-effort.
     */
    public function setVar(string $channel, string $variable, string $value): bool;

    /**
     * Drop retired PJSIP objects (endpoint/AOR/auth/identify/registration) so a
     * sip_domain rename or deleted device does not leave MWI polling a ghost id.
     * Best-effort: missing AMI must not fail apply().
     *
     * @param list<array{type: string, id: string}> $objects
     */
    public function destroyPjsipObjects(array $objects): void;

    /**
     * Move one voicemail between folders (INBOX → Old). Asterisk owns the spool.
     * Best-effort: missing AMI must not fail the Captain message move.
     */
    public function moveVoicemail(string $mailbox, string $context, string $fromFolder, string $messageId, string $toFolder): void;

    /**
     * Remove one voicemail from the phone's mailbox and update the message light. $messageId is the
     * msg_id Asterisk wrote, never a file name: Asterisk gives a freed file name to the next message.
     * Best-effort: missing AMI must not fail the delete.
     */
    public function removeVoicemail(string $mailbox, string $context, string $folder, string $messageId): void;

    /**
     * Reload generated parking, queues, voicemail, features, and dialplan after
     * Sync & Apply. Reload PJSIP only when $reloadPjsip is true.
     * $reloadPjsipModule uses `module reload res_pjsip.so` (needed when UDP/TCP/TLS
     * transports, PJSIP [global], or deleted trunks/anonymous endpoints change - 
     * `pjsip reload` leaves identifier order and missing objects stale; drops WSS
     * REGISTER). Otherwise `pjsip reload` (phones stay). Never `core reload`.
     * Best-effort: missing AMI must not fail apply().
     */
    public function reloadGeneratedConfig(bool $reloadPjsip = true, bool $reloadPjsipModule = false): void;

    /**
     * Ask Asterisk to REGISTER now for these outbound registration object ids.
     *
     * @param list<string> $registrationIds
     */
    public function sendOutboundRegisters(array $registrationIds): void;

    /**
     * Run many AMI actions on one login (AstDB keys, DeviceState, CLI reloads).
     * Nested calls reuse the same socket. Missing AMI must not fail the caller.
     *
     * @param callable(): void $work
     */
    public function runBatch(callable $work): void;

    /**
     * Reload dialplan only (no PJSIP). Portal user settings that compile into
     * extensions_captain.conf take effect without dropping registrations.
     */
    public function reloadDialplan(): void;

    /**
     * Occupied parking spaces from Action: ParkedCalls. Tenant slot mapping stays in the parking module.
     *
     * @return list<array{
     *   lot: string,
     *   space: int,
     *   caller_number: string,
     *   caller_name: string,
     *   parker_number: string,
     *   duration: int,
     *   timeout: int
     * }>
     */
    public function parkedCalls(): array;

    /**
     * Live channels from Action: CoreShowChannels (action socket). Empty if AMI is down.
     *
     * @return list<array{
     *   channel: string,
     *   endpoint: string|null,
     *   state: string,
     *   caller_number: string,
     *   caller_name: string,
     *   connected_number: string,
     *   connected_name: string,
     *   context: string,
     *   exten: string,
     *   duration: int,
     *   uniqueid: string,
     *   linkedid: string
     * }>
     */
    public function coreShowChannels(): array;
}
