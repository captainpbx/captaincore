<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

/**
 * A step another module offers to call flows, such as a script. It is called with
 * Gosub({context},run,1) and answers in two channel variables.
 */
final readonly class CallStep
{
    public const KINDS = ['agi', 'dialplan'];

    /** The answer: letters, numbers and _ . + - only, or empty. */
    public const RESULT = 'CAPTAIN_STEP_RESULT';

    /** "ok" when the step did its work, whatever the answer. */
    public const STATE = 'CAPTAIN_STEP_STATE';

    /** A sound the caller of the step wants a question to use. */
    public const PROMPT = 'CAPTAIN_STEP_PROMPT';

    /**
     * @param list<string> $results answers the step is known to give
     * @param bool $asks whether it asks the caller for something, so a prompt makes sense
     */
    public function __construct(
        public string $kind,
        public string $id,
        public string $name,
        public string $context,
        public array $results,
        public bool $asks = false,
    ) {
    }
}
