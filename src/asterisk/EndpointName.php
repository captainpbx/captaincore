<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

final class EndpointName
{
    public static function pjsip(string $tenantSlug, string $extensionNumber): string
    {
        return $tenantSlug . '-' . $extensionNumber;
    }

    /** @deprecated Prefer registerId(authUsername(...), sipDomain) for phone-facing PJSIP objects. */
    public static function device(string $tenantSlug, string $extensionNumber, int $seq): string
    {
        return $tenantSlug . '-' . $extensionNumber . '-' . max(1, $seq);
    }

    /** Auth username: local number, or `{number}-{seq}` for extra devices on the same extension. */
    public static function authUsername(string $extensionNumber, int $seq): string
    {
        $n = max(1, $seq);

        return $n <= 1 ? $extensionNumber : $extensionNumber . '-' . $n;
    }

    /**
     * PJSIP endpoint/AOR object name for multi-domain identify (REGISTER From user@domain).
     * Example: 1002@acme.sip.example.com
     */
    public static function registerId(string $authUser, string $sipDomain): string
    {
        $user = trim($authUser);
        $domain = strtolower(trim($sipDomain));
        if ($user === '' || $domain === '' || str_contains($user, '@') || str_contains($domain, '@')) {
            throw new \InvalidArgumentException('Invalid register id parts');
        }

        return $user . '@' . $domain;
    }

    /** Left-hand side of registerId (auth username). Legacy slug-ext-seq ids returned unchanged. */
    public static function authUserFromEndpoint(string $endpointId): string
    {
        $pos = strpos($endpointId, '@');
        if ($pos === false) {
            return $endpointId;
        }

        return substr($endpointId, 0, $pos);
    }

    /**
     * Escape @ inside a PJSIP object id for dialplan (Dial, hint, DEVICE_STATE, Set of dial strings).
     * Without this, Asterisk treats user@domain as trunk dial syntax.
     */
    public static function escapePjsipObject(string $endpointId): string
    {
        return str_replace('@', '\\@', $endpointId);
    }

    /**
     * Dialplan Dial() / hint / Page target. Emits e.g. PJSIP/1002\@acme.sip.example.com
     */
    public static function dialPjsip(string $endpointId): string
    {
        return 'PJSIP/' . self::escapePjsipObject($endpointId);
    }

    /**
     * @param list<string> $endpointIds
     */
    public static function dialPjsipJoin(array $endpointIds, string $sep = '&'): string
    {
        return implode($sep, array_map(self::dialPjsip(...), $endpointIds));
    }

    /** DEVICE_STATE(PJSIP/…) with @ escaped for dialplan expressions. */
    public static function deviceStatePjsip(string $endpointId): string
    {
        return 'DEVICE_STATE(' . self::dialPjsip($endpointId) . ')';
    }

    /** Phone context. Alias of fromInternal(). */
    public static function context(string $tenantSlug): string
    {
        return self::fromInternal($tenantSlug);
    }

    public static function fromInternal(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-from-internal';
    }

    public static function fromForeign(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-from-foreign';
    }

    public static function fromPstn(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-from-pstn';
    }

    public static function guard(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-guard';
    }

    public static function capacity(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-capacity';
    }

    public static function extensions(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-extensions';
    }

    public static function features(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-features';
    }

    /** BLF / presence subscribe context - isolated per tenant. */
    public static function hints(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-hints';
    }

    /** Custom DeviceState name for app presence (never bare extension number). */
    public static function presenceDevice(string $tenantSlug, string $extensionNumber): string
    {
        return 'Custom:captain-pres-' . $tenantSlug . '-' . $extensionNumber;
    }

    /** DEVICE_STATE(Custom:captain-pres-…) for live call gating. */
    public static function presenceDeviceState(string $tenantSlug, string $extensionNumber): string
    {
        return 'DEVICE_STATE(' . self::presenceDevice($tenantSlug, $extensionNumber) . ')';
    }

    /** AstDB family for always-forward (CFA). Key = {slug}/{number}. */
    public static function callForwardFamily(): string
    {
        return 'CF';
    }

    public static function callForwardKey(string $tenantSlug, string $extensionNumber): string
    {
        return $tenantSlug . '/' . $extensionNumber;
    }

    /** Dialplan ${DB(CF/slug/num)}. */
    public static function callForwardDb(string $tenantSlug, string $extensionNumber): string
    {
        return 'DB(' . self::callForwardFamily() . '/' . self::callForwardKey($tenantSlug, $extensionNumber) . ')';
    }

    /** AstDB family for business-hours override. Key = {slug}/{profileId}. */
    public static function businessHoursFamily(): string
    {
        return 'BH';
    }

    public static function businessHoursKey(string $tenantSlug, string $profileId): string
    {
        return $tenantSlug . '/' . $profileId;
    }

    public static function businessHoursDb(string $tenantSlug, string $profileId): string
    {
        return 'DB(' . self::businessHoursFamily() . '/' . self::businessHoursKey($tenantSlug, $profileId) . ')';
    }

    /** Custom DeviceState for in-call BLF (PJSIP user@domain DEVICE_STATE is INVALID). */
    public static function callStateDevice(string $tenantSlug, string $extensionNumber): string
    {
        return 'Custom:captain-call-' . $tenantSlug . '-' . $extensionNumber;
    }

    /**
     * @return array{slug: string, number: string}|null
     */
    public static function parseCallStateDevice(string $device): ?array
    {
        $device = trim($device);
        $prefix = 'Custom:captain-call-';
        if (!str_starts_with($device, $prefix)) {
            return null;
        }
        $rest = substr($device, strlen($prefix));
        $pos = strrpos($rest, '-');
        if ($pos === false || $pos === 0 || $pos === strlen($rest) - 1) {
            return null;
        }

        return [
            'slug' => substr($rest, 0, $pos),
            'number' => substr($rest, $pos + 1),
        ];
    }

    /** Gosub target for Dial U() so BLF goes INUSE after answer. */
    public static function callStateContext(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-callstate';
    }

    /** Per-desk greeting pick: sets CAPTAIN_GREET_OUT / CAPTAIN_GREET_IN. */
    public static function answerGreetPick(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-greet-pick';
    }

    /** Dial U() / callstate Gosub: play the answer greeting on the called leg. */
    public static function answerGreet(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-greet';
    }

    /** Per-call agent pick: maps prompt ULID to greeting path. */
    public static function answerGreetAgent(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-greet-agent';
    }

    /** Hangup handler / h-extension: always clear in-call BLF (Dial() next-priority is skipped on BYE). */
    public static function callClearContext(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-callclear';
    }

    /**
     * BLF hint: Custom in-call lamp plus portal presence. Do not include PJSIP/user@domain - 
     * DEVICE_STATE for those objects is INVALID and hides INUSE/RINGING.
     *
     * @param list<string> $endpointIds
     */
    public static function presenceHint(string $tenantSlug, string $extensionNumber, array $endpointIds = []): string
    {
        $parts = [self::callStateDevice($tenantSlug, $extensionNumber), self::presenceDevice($tenantSlug, $extensionNumber)];

        return implode('&', $parts);
    }

    public static function intertenant(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-intertenant';
    }

    public static function outbound(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-outbound';
    }

    /** Calling Policy gate - included instead of outbound from from-internal. */
    public static function callingGate(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-calling-gate';
    }

    /** Per-policy outbound allow context (policy id lowercased). */
    public static function callingPolicy(string $tenantSlug, string $policyId): string
    {
        return 'tenant-' . $tenantSlug . '-pol-' . strtolower($policyId);
    }

    /** Shared Gosub checks (internal / feature / destination). */
    public static function callingCheck(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-calling-check';
    }

    /** Last-include catch-all: unknown numbers play an announcement instead of hanging up silent. */
    public static function unmatched(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-unmatched';
    }

    public static function inbound(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-inbound';
    }

    /** Per-flow IVR context. Flow id is lowercased (DialplanFragment allows [a-z0-9-]). */
    public static function ivr(string $tenantSlug, string $flowId): string
    {
        return 'tenant-' . $tenantSlug . '-ivr-' . strtolower($flowId);
    }

    /** Per voice agent context; "run" is its subroutine, "s" its destination entry. */
    public static function aiAgent(string $tenantSlug, string $agentId): string
    {
        return 'tenant-' . $tenantSlug . '-ai-' . strtolower($agentId);
    }

    public static function ivrMenu(string $tenantSlug, string $flowId, string $nodeId): string
    {
        return self::ivr($tenantSlug, $flowId) . '-m-' . strtolower($nodeId);
    }

    /** Per Business Hours profile context. */
    public static function businessHours(string $tenantSlug, string $profileId): string
    {
        return 'tenant-' . $tenantSlug . '-businesshours-' . strtolower($profileId);
    }

    /** Per announcement context: play prompt then Goto destination. */
    public static function announcement(string $tenantSlug, string $announcementId): string
    {
        return 'tenant-' . $tenantSlug . '-announcement-' . strtolower($announcementId);
    }

    /** Shared context for all queues in a tenant (exten = queue number). */
    public static function queues(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-queues';
    }

    /** Re-enter a queue with QUEUE_PRIO (supervisor drag-reorder). Exten = queueNumber*prio. */
    public static function queuePrio(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-queue-prio';
    }

    /** Force-assign a waiting caller to an agent (supervisor). Exten = agent number. */
    public static function queueAssign(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-queue-assign';
    }

    /**
     * Queue member dial target - rings devices only.
     * Must not Answer()/Busy()/VM (that would steal ringall from other agents).
     */
    public static function queueAgent(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-queue-agent';
    }

    /**
     * Queue StateInterface - BLF hint (call + presence). Keep this short: Asterisk
     * truncates long state_interface strings (~80 chars), which broke &-joined Customs.
     * Pause is AMI QueuePause + Custom:captain-qpause in queue-agent dialplan.
     */
    public static function queueMemberState(string $tenantSlug, string $extensionNumber): string
    {
        return 'hint:' . $extensionNumber . '@' . self::hints($tenantSlug);
    }

    /** Custom DeviceState for queue pause (INUSE = paused - not offered). */
    public static function queuePauseDevice(string $tenantSlug, string $extensionNumber): string
    {
        return 'Custom:captain-qpause-' . $tenantSlug . '-' . $extensionNumber;
    }

    public static function queuePauseDeviceState(string $tenantSlug, string $extensionNumber): string
    {
        return 'DEVICE_STATE(' . self::queuePauseDevice($tenantSlug, $extensionNumber) . ')';
    }

    /** Custom DeviceState for dynamic queue login (INUSE = logged in to at least one queue). */
    public static function queueLoginDevice(string $tenantSlug, string $extensionNumber): string
    {
        return 'Custom:captain-qlogin-' . $tenantSlug . '-' . $extensionNumber;
    }

    public static function queueLoginDeviceState(string $tenantSlug, string $extensionNumber): string
    {
        return 'DEVICE_STATE(' . self::queueLoginDevice($tenantSlug, $extensionNumber) . ')';
    }

    /** Asterisk queue name is tenant-scoped so two tenants can both use 600. */
    public static function queueName(string $tenantSlug, string $number): string
    {
        return $tenantSlug . '-' . $number;
    }

    /** Shared context for all ring groups in a tenant (exten = group number). */
    public static function ringgroups(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-ringgroups';
    }

    /** Shared context for conference rooms + directory (exten = room or directory number). */
    public static function conferences(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-conferences';
    }

    /** Process-global ConfBridge name. Never show in the UI. */
    public static function conferenceBridge(string $tenantSlug, string $number): string
    {
        return 'conf-' . $tenantSlug . '-' . $number;
    }

    /** ConfBridge profile/menu section. $kind is user, admin, bridge, umenu, or amenu. */
    public static function conferenceProfile(string $tenantSlug, string $number, string $kind): string
    {
        $kind = preg_replace('/[^a-z]/', '', strtolower($kind)) ?: 'user';

        return 'c-' . $tenantSlug . '-' . $number . '-' . $kind;
    }

    /** Lot extension + slot retrieve / directed park. */
    public static function parking(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-parking';
    }

    /** Parked-call timeout (comebackcontext). Asterisk uses flattened PARKER or `s`. */
    public static function parkingTimeout(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-park-timeout';
    }

    /** Page groups + intercom. */
    public static function page(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-page';
    }

    /** Local destinations so Page() can Dial PJSIP with auto-answer predial. */
    public static function pageOut(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-page-out';
    }

    /** Predial Gosub: Alert-Info, Call-Info, Answer-Mode on the callee PJSIP INVITE. */
    public static function pageAutoAnswer(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-page-aa';
    }

    public static function pageLocalDial(string $tenantSlug, string $endpointId): string
    {
        return 'Local/' . self::ringLocalExten($endpointId) . '@' . self::pageOut($tenantSlug) . '/n';
    }

    /**
     * Attended/blind transfer jail: extensions, features, parking, paging, ring groups.
     * Does not include outbound or inter-tenant.
     */
    public static function transfer(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-transfer';
    }

    public static function ringDevice(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-ring-device';
    }

    /** Gosub: start MixMonitor or enable in-call *1 from extension / route policy. */
    public static function record(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-record';
    }

    public static function recordInbound(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-recin';
    }

    public static function recordOutbound(string $tenantSlug): string
    {
        return 'tenant-' . $tenantSlug . '-recout';
    }

    /**
     * Local/ EXTEN for a PJSIP endpoint. @ cannot appear in Local EXTEN (Asterisk
     * would treat it as context), so it becomes _at_ like auth object names.
     */
    public static function ringLocalExten(string $endpointId): string
    {
        return str_replace('@', '_at_', $endpointId);
    }

    /** Independent Local channel so WebRTC ICE cannot stall a desk Dial() fork. */
    public static function ringLocalDial(string $tenantSlug, string $endpointId): string
    {
        return 'Local/' . self::ringLocalExten($endpointId) . '@' . self::ringDevice($tenantSlug) . '/n';
    }

    /** Globally unique res_parking section name (never shown in the UI). */
    public static function parkingLot(string $tenantSlug, string $lotId): string
    {
        $key = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $lotId) ?? '');
        if ($key === '') {
            throw new \InvalidArgumentException('Invalid parking lot id');
        }

        return 'park-' . $tenantSlug . '-' . $key;
    }

    /** Globally unique MOH class name for a tenant class. */
    public static function mohClass(string $tenantSlug, string $classId): string
    {
        return 't-' . $tenantSlug . '-' . strtolower($classId);
    }

    public static function anonymous(string $sipDomain = ''): string
    {
        $domain = strtolower(trim($sipDomain));

        return $domain === '' ? 'anonymous' : 'anonymous@' . $domain;
    }

    /** Jail for leftover INVITEs that matched the bare anonymous endpoint. */
    public static function anonymousJail(): string
    {
        return 'captain-anonymous';
    }

    public static function trunk(string $tenantSlug, string $trunkId): string
    {
        return 'trunk-' . $tenantSlug . '-' . strtolower(substr($trunkId, -10));
    }

    public static function trunkAuth(string $tenantSlug, string $trunkId): string
    {
        return self::trunk($tenantSlug, $trunkId) . '-auth';
    }

    public static function trunkIdentify(string $tenantSlug, string $trunkId): string
    {
        return self::trunk($tenantSlug, $trunkId) . '-identify';
    }

    public static function trunkRegistration(string $tenantSlug, string $trunkId): string
    {
        return self::trunk($tenantSlug, $trunkId) . '-reg';
    }

    public static function auth(string $tenantSlug, string $extensionNumber): string
    {
        return self::pjsip($tenantSlug, $extensionNumber) . '-auth';
    }

    /** Auth object name; @ in endpoint ids becomes _at_ (Asterisk section-safe). */
    public static function authForEndpoint(string $endpointId): string
    {
        return str_replace('@', '_at_', $endpointId) . '-auth';
    }

    public static function aor(string $tenantSlug, string $extensionNumber): string
    {
        return self::pjsip($tenantSlug, $extensionNumber);
    }
}
