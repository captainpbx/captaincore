<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

/**
 * How an IVR step and a voice agent work together. The step sets these on the channel; each holds
 * "context,exten,1" or nothing. Without ELSE_PATH the agent's own fallback is used.
 */
final class AiStep
{
    /** The step itself, for a caller who comes back after a transfer nobody answered. */
    public const HOME = 'CAPTAIN_AI_HOME';

    /** Where the IVR wants callers when the agent cannot help them. */
    public const ELSE_PATH = 'CAPTAIN_AI_ELSE';
}
