<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing\Rehearsal;

use CaptainPbx\CaptainCore\Config\ApplyState;
use CaptainPbx\CaptainCore\Importing\Rehearsal;

/**
 * The "changes waiting" flag is one row for the whole system. Setting it inside a rehearsal would keep that row
 * locked until the rollback, and every other save on the system would wait for it.
 */
final class RehearsalApplyState implements ApplyState
{
    public function __construct(
        private readonly ApplyState $inner,
        private readonly Rehearsal $rehearsal,
    ) {
    }

    public function markPending(): void
    {
        if ($this->rehearsal->active()) {
            $this->rehearsal->hold('apply_flag', 'pending');

            return;
        }
        $this->inner->markPending();
    }

    public function markApplied(): void
    {
        if ($this->rehearsal->active()) {
            $this->rehearsal->hold('apply_flag', 'applied');

            return;
        }
        $this->inner->markApplied();
    }

    public function pending(): bool
    {
        return $this->inner->pending();
    }
}
