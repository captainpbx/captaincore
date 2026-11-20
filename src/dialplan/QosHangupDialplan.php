<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

/**
 * Snapshot Asterisk RTCP quality at hangup. Empty stats skip the UserEvent (best-effort).
 *
 * Asterisk 22 PJSIP: CHANNEL(rtcp,<stat>,audio) only. Media Experience Score is 0–100;
 * CdrQos converts that to MOS 1.00–5.00. Do not read CHANNEL(rtpqos,…) - that is the
 * old SIP stack and func_channel warns on every hangup. Do not use rtcp argument `lp`
 * (lost packets); PJSIP names that `rxploss` / `txploss`.
 */
final class QosHangupDialplan
{
    public const CONTEXT = 'captain-qos-hangup';

    public static function pushApp(): string
    {
        return 'Set(CHANNEL(hangup_handler_push)=' . self::CONTEXT . ',s,1)';
    }

    public static function fragment(): DialplanFragment
    {
        $empty = '"${CAPTAIN_MOS}" = "" | "${CAPTAIN_MOS}" = "0" | "${CAPTAIN_MOS}" = "0.000000" | "${CAPTAIN_MOS}" = "(null)" | "${CAPTAIN_MOS}" = "-1"';
        $body = '[' . self::CONTEXT . "]\n";
        $body .= "exten => s,1,NoOp(CaptainPBX QoS)\n";
        $body .= ' same => n,GotoIf($["${CHANNEL(accountcode)}" = ""]?done)' . "\n";
        foreach ([
            'CHANNEL(rtcp,txmes,audio)',
            'CHANNEL(rtcp,rxmes,audio)',
            'CHANNEL(rtcp,local_normdevmes,audio)',
        ] as $i => $expr) {
            $body .= ' same => n,Set(CAPTAIN_MOS=${' . $expr . "})\n";
            $body .= ' same => n,GotoIf($[' . $empty . ']?nxt' . $i . ')' . "\n";
            $body .= " same => n,Goto(have)\n";
            $body .= ' same => n(nxt' . $i . "),NoOp()\n";
        }
        $body .= " same => n,Goto(done)\n";
        $body .= " same => n(have)," . self::firstStat('CAPTAIN_JIT', [
            'CHANNEL(rtcp,rxjitter,audio)',
        ]);
        $body .= ' same => n,' . self::firstStat('CAPTAIN_RX', [
            'CHANNEL(rtcp,rxcount,audio)',
        ]);
        $body .= ' same => n,' . self::firstStat('CAPTAIN_LP', [
            'CHANNEL(rtcp,rxploss,audio)',
            'CHANNEL(rtcp,txploss,audio)',
        ]);
        $body .= ' same => n,' . self::firstStat('CAPTAIN_RTT', [
            'CHANNEL(rtcp,rtt,audio)',
        ]);
        $body .= ' same => n,UserEvent(CaptainQos,Tenant: ${CHANNEL(accountcode)}'
            . ',Linkedid: ${CHANNEL(linkedid)},Uniqueid: ${UNIQUEID}'
            . ',Mos: ${CAPTAIN_MOS},Jitter: ${CAPTAIN_JIT},Lost: ${CAPTAIN_LP}'
            . ',Rx: ${CAPTAIN_RX},Rtt: ${CAPTAIN_RTT},Channel: ${CHANNEL})' . "\n";
        $body .= " same => n(done),Return()\n\n";

        return new DialplanFragment(self::CONTEXT, $body, 'cdr');
    }

    /** @param list<string> $exprs */
    private static function firstStat(string $var, array $exprs): string
    {
        $out = 'Set(' . $var . '=${' . $exprs[0] . "})\n";
        for ($i = 1, $n = count($exprs); $i < $n; $i++) {
            $out .= ' same => n,GotoIf($["${' . $var . '}" != ""]?ok' . $var . $i . ')' . "\n";
            $out .= ' same => n,Set(' . $var . '=${' . $exprs[$i] . "})\n";
            $out .= ' same => n(ok' . $var . $i . "),NoOp()\n";
        }

        return $out;
    }
}
