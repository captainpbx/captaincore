<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

use CaptainPbx\CaptainCore\Database\Connection;

/**
 * Runs real writes in one database transaction and always rolls them back.
 *
 * While it runs, the phone system, mail, the system agent, the job queue, presence and the shared cache are held
 * back: each call is counted instead of made, so the result can say what would have happened.
 */
final class Rehearsal
{
    private const SAMPLES = 20;

    private bool $active = false;

    /** @var array<string, int> */
    private array $counts = [];

    /** @var array<string, list<string>> */
    private array $samples = [];

    public function __construct(
        private readonly Connection $db,
    ) {
    }

    public function active(): bool
    {
        return $this->active;
    }

    /** A call to the outside that was held back. */
    public function hold(string $channel, string $what): void
    {
        $this->counts[$channel] = ($this->counts[$channel] ?? 0) + 1;
        if (count($this->samples[$channel] ?? []) < self::SAMPLES) {
            $this->samples[$channel][] = $what;
        }
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return array{result: T, held: array<string, int>, samples: array<string, list<string>>}
     */
    public function run(callable $fn): array
    {
        if ($this->active) {
            throw new \LogicException('rehearsal_nested');
        }
        if ($this->db->inTransaction()) {
            // Rolling back would also undo the caller's own work.
            throw new \LogicException('rehearsal_inside_transaction');
        }
        $this->counts = [];
        $this->samples = [];
        $this->db->begin();
        $this->active = true;
        try {
            $result = $fn();
            if (!$this->db->pdo()->inTransaction()) {
                // A schema change commits on its own, so these writes may have been saved.
                throw new \RuntimeException('rehearsal_transaction_lost');
            }
        } finally {
            $this->active = false;
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }

        return ['result' => $result, 'held' => $this->counts, 'samples' => $this->samples];
    }
}
