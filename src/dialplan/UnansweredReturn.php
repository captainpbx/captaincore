<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

/**
 * Where a caller goes when nobody took the call and it would otherwise be hung up. Whoever sends a
 * caller on may set it; extensions, ring groups and queues check it only where they have nothing
 * else for the caller. A voicemail box or another destination chosen by the admin always wins.
 *
 * The variable is not inherited, so phones rung for the caller never see it. A caller a person has
 * transferred is that person's call, so it no longer counts there.
 */
final class UnansweredReturn
{
    public const VARIABLE = 'CAPTAIN_UNANSWERED';

    public static function set(string $context, string $exten): string
    {
        return 'Set(' . self::VARIABLE . '=' . $context . ',' . $exten . ',1)';
    }

    public static function clear(): string
    {
        return 'Set(' . self::VARIABLE . '=)';
    }

    /** Sends the caller back when somebody asked for that, otherwise does nothing. */
    public static function check(): string
    {
        return 'GotoIf($["${' . self::VARIABLE . '}" != "" & "${BLINDTRANSFER}" = ""]?${' . self::VARIABLE . '})';
    }

    /**
     * Puts the check in front of a destination that only hangs up.
     *
     * @param list<string> $apps compiled destination
     * @return list<string>
     */
    public static function before(array $apps): array
    {
        foreach ($apps as $app) {
            if (preg_match('/^(NoOp|Hangup)\(/i', $app) !== 1) {
                return $apps;
            }
        }

        return [self::check(), ...$apps];
    }
}
