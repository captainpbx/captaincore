<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

/**
 * Dialplan UserEvent so ingest can name in-call steps (ring group, park, page, busy).
 */
final class CallStepUserEvent
{
    public static function app(string $kind, string $slug, string $name = '', string $exten = ''): string
    {
        return 'UserEvent(CaptainCallStep,Kind: ' . self::token($kind)
            . ',Name: ' . self::token($name)
            . ',Exten: ' . self::token($exten)
            . ',Tenant: ' . self::token($slug)
            . ',Linkedid: ${CHANNEL(linkedid)},Uniqueid: ${UNIQUEID},Caller: ${CALLERID(num)})';
    }

    private static function token(string $value): string
    {
        return str_replace(["\r", "\n", ')', ',', ':'], '', $value);
    }
}
