<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

/**
 * Classifies AMI frames before Redis so CDR, queue facts, and hot state do not share one queue.
 */
final class AmiEventLane
{
    public const CDR = 'cdr';
    public const QUEUE = 'queue';
    public const HOT = 'hot';
    public const DROP = 'drop';

    /** Existing durable stream - CDR/CEL stay here so the current drain keeps working. */
    public const STREAM_CDR = RedisAmiEventBus::STREAM;
    public const STREAM_QUEUE = 'captain:ami:queue';

    /**
     * @param array<string, mixed> $headers
     */
    public static function of(string $eventName, array $headers = []): string
    {
        $name = strtolower(trim($eventName));
        if ($name === 'userevent') {
            $ue = strtolower(trim(self::header($headers, 'UserEvent', 'userevent')));
            if ($ue === 'captainqueueoverflow') {
                return self::QUEUE;
            }

            return self::CDR;
        }

        return match ($name) {
            'cel',
            'blindtransfer',
            'attendedtransfer',
            'messagewaiting',
            'confbridgejoin',
            'confbridgeleave',
            'confbridgestart',
            'confbridgeend',
            'parkedcall',
            'unparkedcall',
            'parkedcallgiveup',
            'parkedcalltimeout',
            'originateresponse',
            'pickup' => self::CDR,
            'queuecallerjoin',
            'queuecallerleave',
            'queuecallerabandon',
            'agentcalled',
            'agentringnoanswer',
            'agentconnect',
            'agentcomplete',
            'agentdump',
            'queuememberadded',
            'queuememberremoved' => self::QUEUE,
            // Pause must update MariaDB so *47 can unpause after Asterisk autopause.
            'queuememberpause' => self::QUEUE,
            'queuememberstatus',
            'queuememberpenalty',
            'devicestatechange',
            'extensionstatus',
            'confbridgetalking' => self::HOT,
            default => self::DROP,
        };
    }

    public static function stream(string $lane): string
    {
        return match ($lane) {
            self::QUEUE => self::STREAM_QUEUE,
            self::CDR => self::STREAM_CDR,
            default => '',
        };
    }

    /**
     * @param array<string, mixed> $headers
     */
    private static function header(array $headers, string ...$keys): string
    {
        foreach ($keys as $key) {
            $value = $headers[$key] ?? null;
            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
            foreach ($headers as $hk => $hv) {
                if (strcasecmp((string) $hk, $key) === 0 && is_scalar($hv) && trim((string) $hv) !== '') {
                    return trim((string) $hv);
                }
            }
        }

        return '';
    }
}
