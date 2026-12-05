<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\CaptainCore\Database\Ulid as UlidGen;
use CaptainPbx\CaptainCore\Tenancy\NullTenantLookup;
use CaptainPbx\CaptainCore\Tenancy\TenantLookup;

final class CelNormalizer
{
    public function __construct(
        private readonly TenantLookup $tenants = new NullTenantLookup(),
    ) {
    }

    public function normalize(CelRow $row): ?DomainEvent
    {
        $tenantId = $this->resolveTenantId($row);
        if ($tenantId === '' || !Ulid::isValid($tenantId)) {
            return null;
        }
        $type = self::domainType($row->eventType, $row->raw);
        if ($type === null) {
            return null;
        }

        $raw = $row->raw;
        $get = self::rawGetter();
        $extra = $get($raw, 'Extra', 'extra');
        $parsed = self::parseExtra($extra);

        return new DomainEvent(
            UlidGen::generate(),
            $type,
            $tenantId,
            'cel',
            $row->id > 0 && $row->id <= 2147483647 ? $row->id : null,
            $row->eventtime,
            [
                'uniqueid' => $row->uniqueid,
                'linkedid' => $row->linkedid !== '' ? $row->linkedid : $row->uniqueid,
                'cid_num' => $row->cidNum,
                'exten' => $row->exten,
                'channel' => $row->channame,
                'eventtype' => $row->eventType,
                'context' => $get($raw, 'Context', 'context'),
                'userfield' => $get($raw, 'Userfield', 'UserField', 'userfield'),
                'extra' => $extra,
                'digit' => $parsed['digit'],
                'transfer_exten' => $parsed['transfer_exten'],
                'peer' => $parsed['peer'],
                'dest_linkedid' => $parsed['dest_linkedid'],
                'parking_space' => $parsed['parking_space'],
                'retriever' => $parsed['retriever'],
                'hangup_cause' => $get($raw, 'HangupCause', 'Cause', 'hangupcause', 'hangup_cause'),
                'appname' => $get($raw, 'AppName', 'appname', 'Application'),
                'appdata' => $get($raw, 'AppData', 'appdata'),
                'conference' => self::conferenceFromAppData($get($raw, 'AppData', 'appdata')),
            ],
        );
    }

    /**
     * Map an Asterisk CEL EventName to a reporting type. Never leave a bare call.cel
     * when the CEL name is known.
     *
     * @param array<string, mixed> $raw
     */
    public static function domainType(string $eventType, array $raw = []): ?string
    {
        $event = strtoupper(trim($eventType));
        $app = self::appName($raw);
        if (($event === 'APP_START' || $event === 'APP_END') && self::isNoisyApp($app)) {
            return null;
        }
        $mapped = match ($event) {
            'CHAN_START', 'CHANNEL_START' => 'call.started',
            'CHAN_END', 'CHANNEL_END' => 'call.channel_end',
            'ANSWER' => 'call.answered',
            'HANGUP' => 'call.hangup',
            'BRIDGE_ENTER', 'BRIDGE_START' => 'call.bridged',
            'BRIDGE_EXIT', 'BRIDGE_END' => 'call.unbridged',
            'APP_START' => self::appStartType($app),
            'APP_END' => self::appEndType($app),
            'STREAM_BEGIN' => 'call.stream_start',
            'STREAM_END' => 'call.stream_end',
            'PARK_START' => 'call.parked',
            'PARK_END' => 'call.unparked',
            'BLINDTRANSFER' => 'call.blind_transfer',
            'ATTENDEDTRANSFER' => 'call.attended_transfer',
            'PICKUP' => 'call.pickup',
            'FORWARD' => 'call.forwarded',
            'CONF_ENTER' => 'call.conference',
            'CONF_EXIT' => 'call.conference_end',
            'HOLD' => 'call.hold',
            'UNHOLD' => 'call.unhold',
            'HOOKFLASH' => 'call.hookflash',
            '3PCC_BEGIN' => 'call.originate',
            'LINKEDID_END' => 'call.linked_end',
            'DTMF' => 'call.dtmf',
            'LOCAL_OPTIMIZE', 'LOCAL_OPTIMIZE_BEGIN' => 'call.local_optimize',
            'AI_START' => 'call.ai_start',
            'AI_END' => 'call.ai_end',
            'AI_TRANSFER' => 'call.ai_transfer',
            'AI_SKIPPED' => 'call.ai_skipped',
            'USER_DEFINED' => 'call.user',
            '' => 'call.cel',
            default => '',
        };
        if ($mapped !== '') {
            return $mapped;
        }
        $slug = strtolower(preg_replace('/[^A-Z0-9]+/', '_', $event) ?? '');
        $slug = trim($slug, '_');

        return $slug !== '' ? 'call.' . $slug : 'call.cel';
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function appName(array $raw): string
    {
        foreach (['appname', 'AppName', 'Application', 'application'] as $key) {
            if (isset($raw[$key]) && (string) $raw[$key] !== '') {
                return strtolower(trim((string) $raw[$key]));
            }
        }

        return '';
    }

    public static function appStartType(string $app): string
    {
        return match ($app) {
            'dial' => 'call.dial',
            'queue' => 'call.queue',
            'confbridge', 'meetme' => 'call.conference',
            'page' => 'call.page',
            'park', 'parkedcall' => 'call.park_app',
            'busy' => 'call.busy',
            'congestion' => 'call.congestion',
            'voicemail', 'voicemailmain' => 'call.voicemail',
            'mixmonitor', 'stopmixmonitor' => 'call.recording',
            'playback', 'background' => 'call.prompt',
            'waitexten', 'read' => 'call.digit_collect',
            'chanspy' => 'call.spy',
            default => 'call.app_start',
        };
    }

    public static function appEndType(string $app): string
    {
        return match ($app) {
            'queue' => 'call.queue_end',
            'confbridge', 'meetme' => 'call.conference_end',
            'page' => 'call.page_end',
            'dial' => 'call.dial_end',
            default => 'call.app_end',
        };
    }

    public static function isNoisyApp(string $app): bool
    {
        return in_array($app, [
            'noop', 'set', 'mset', 'gosub', 'return', 'goto', 'gotoif', 'gotoiftime',
            'execif', 'verbose', 'progress', 'wait', 'ringing', 'answer', 'hangup',
            'stackpop', 'gosubif', 'tryexec', 'celgenuserevent', 'macro', 'macroexclusive', 'while', 'endwhile', 'exitwhile',
            'if', 'endif', 'else', 'elseif', 'continuewhile',
        ], true);
    }

    /**
     * @return array{digit: string, transfer_exten: string, peer: string, dest_linkedid: string, parking_space: string, retriever: string}
     */
    public static function parseExtra(string $extra): array
    {
        $out = [
            'digit' => '',
            'transfer_exten' => '',
            'peer' => '',
            'dest_linkedid' => '',
            'parking_space' => '',
            'retriever' => '',
        ];
        $extra = trim($extra);
        if ($extra === '') {
            return $out;
        }
        if (strlen($extra) === 1 && preg_match('/^[0-9*#A-D]$/', $extra) === 1) {
            $out['digit'] = $extra;

            return $out;
        }
        $json = json_decode($extra, true);
        if (!is_array($json)) {
            return $out;
        }
        foreach (['digit', 'dtmf', 'key'] as $key) {
            if (isset($json[$key]) && (string) $json[$key] !== '') {
                $out['digit'] = (string) $json[$key];
                break;
            }
        }
        foreach (['extension', 'exten', 'target_exten', 'transfer_exten'] as $key) {
            if (isset($json[$key]) && (string) $json[$key] !== '') {
                $out['transfer_exten'] = (string) $json[$key];
                break;
            }
        }
        foreach (['peer', 'transferee', 'target'] as $key) {
            if (isset($json[$key]) && (string) $json[$key] !== '') {
                $out['peer'] = (string) $json[$key];
                break;
            }
        }
        foreach (['dest_linkedid', 'transferee_channel_linkedid', 'transferer_channel2_linkedid', 'transferee_linkedid', 'linkedid2'] as $key) {
            if (isset($json[$key]) && (string) $json[$key] !== '') {
                $out['dest_linkedid'] = (string) $json[$key];
                break;
            }
        }
        foreach (['parking_space', 'parkingspace', 'parking_slot', 'space'] as $key) {
            if (isset($json[$key]) && (string) $json[$key] !== '') {
                $out['parking_space'] = (string) $json[$key];
                break;
            }
        }
        foreach (['retriever', 'retriever_channel_name', 'unparker'] as $key) {
            if (isset($json[$key]) && (string) $json[$key] !== '') {
                $out['retriever'] = (string) $json[$key];
                break;
            }
        }

        return $out;
    }

    /**
     * CHAN_START often fires before dialplan Set(CHANNEL(accountcode)=…).
     * Fall back to tenant context or PJSIP domain in the channel name.
     */
    public function resolveTenantId(CelRow $row): string
    {
        if (Ulid::isValid($row->accountcode)) {
            return $row->accountcode;
        }
        $get = self::rawGetter();
        $hints = [
            self::slugFromContext($get($row->raw, 'Context', 'context')),
            self::domainFromChannel($row->channame),
            self::sipFromUserfield($get($row->raw, 'Userfield', 'UserField', 'userfield')),
            self::slugFromConference(self::conferenceFromAppData($get($row->raw, 'AppData', 'appdata'))),
            self::slugFromConference($get($row->raw, 'Conference', 'conference')),
        ];
        foreach ($hints as $hint) {
            if ($hint === '') {
                continue;
            }
            $id = $this->tenants->idBySlugOrDomain($hint);
            if (is_string($id) && Ulid::isValid($id)) {
                return $id;
            }
        }

        return '';
    }

    public static function slugFromContext(string $context): string
    {
        if (preg_match('/^tenant-([a-z0-9]+)-/i', trim($context), $m) === 1) {
            return strtolower($m[1]);
        }

        return '';
    }

    /** ConfBridge name is `conf-{slug}-{number}` (process-global). */
    public static function slugFromConference(string $conference): string
    {
        if (preg_match('/^conf-(.+)-(\d{2,8})$/', trim($conference), $m) === 1) {
            return strtolower($m[1]);
        }

        return '';
    }

    /** ConfBridge() first argument from CEL AppData. */
    public static function conferenceFromAppData(string $appdata): string
    {
        $first = trim(explode(',', $appdata, 2)[0]);
        if (preg_match('/^conf-.+-\d{2,8}$/', $first) === 1) {
            return $first;
        }

        return '';
    }

    public static function domainFromChannel(string $channel): string
    {
        if (preg_match('/@((?:[A-Za-z0-9-]+\.)+[A-Za-z]{2,})/', $channel, $m) === 1) {
            return strtolower($m[1]);
        }

        return '';
    }

    public static function sipFromUserfield(string $userfield): string
    {
        if (preg_match('/(?:^|;)sip=([^;]+)/i', $userfield, $m) === 1) {
            return strtolower(trim($m[1]));
        }

        return '';
    }

    /**
     * @return callable(array<string, mixed>, string ...): string
     */
    private static function rawGetter(): callable
    {
        return static function (array $raw, string ...$keys): string {
            foreach ($keys as $k) {
                if (isset($raw[$k]) && $raw[$k] !== '' && $raw[$k] !== null) {
                    return (string) $raw[$k];
                }
                foreach ($raw as $hk => $hv) {
                    if (strcasecmp((string) $hk, $k) === 0 && $hv !== '' && $hv !== null) {
                        return (string) $hv;
                    }
                }
            }

            return '';
        };
    }
}
