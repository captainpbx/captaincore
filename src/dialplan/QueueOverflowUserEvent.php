<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

/**
 * Dialplan UserEvent so queue facts can name timeout / full / empty / key exits.
 * AMI QueueCallerLeave does not say why the caller left.
 */
final class QueueOverflowUserEvent
{
    public static function app(string $reason, string $slug, string $queueName): string
    {
        return 'UserEvent(CaptainQueueOverflow,Reason: ' . self::token($reason)
            . ',Queue: ' . self::token($queueName)
            . ',Tenant: ' . self::token($slug)
            . ',Linkedid: ${CHANNEL(linkedid)},Uniqueid: ${UNIQUEID},Caller: ${CALLERID(num)})';
    }

    private static function token(string $value): string
    {
        return str_replace(["\r", "\n", ')', ',', ':'], '', $value);
    }
}
