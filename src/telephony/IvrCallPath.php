<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * IVR path steps for a call (linkedid). Implemented by the IVR module; Null when IVR is off.
 *
 * @phpstan-type IvrStep array{
 *   kind: 'ivr',
 *   occurred_at: string,
 *   label: string,
 *   type: string,
 *   flow_id: string,
 *   node_id: string,
 *   node_kind: string,
 *   input: string,
 *   outcome: string,
 *   goal_reached: bool,
 *   seq: int,
 *   linkedid: string,
 *   session_id: string
 * }
 */
interface IvrCallPath
{
    /**
     * Ordered path steps for one cradle (tenant from CurrentTenant).
     *
     * @return list<IvrStep>
     */
    public function stepsForLinkedid(string $linkedid): array;
}
