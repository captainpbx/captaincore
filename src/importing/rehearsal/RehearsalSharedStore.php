<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing\Rehearsal;

use CaptainPbx\CaptainCore\Cache\SharedStore;
use CaptainPbx\CaptainCore\Importing\Rehearsal;

/** Hand-offs to the local services are held back during a rehearsal, and nothing is taken off their lists. */
final class RehearsalSharedStore implements SharedStore
{
    public function __construct(
        private readonly SharedStore $inner,
        private readonly Rehearsal $rehearsal,
    ) {
    }

    public function put(string $key, array $value, int $ttlSeconds): void
    {
        if (!$this->held('put')) {
            $this->inner->put($key, $value, $ttlSeconds);
        }
    }

    public function get(string $key): ?array
    {
        return $this->inner->get($key);
    }

    public function delete(string $key): void
    {
        if (!$this->held('delete')) {
            $this->inner->delete($key);
        }
    }

    public function push(string $list, array $value): void
    {
        if (!$this->held('push')) {
            $this->inner->push($list, $value);
        }
    }

    public function drain(string $list, int $max = 100): array
    {
        return $this->held('drain') ? [] : $this->inner->drain($list, $max);
    }

    private function held(string $what): bool
    {
        if (!$this->rehearsal->active()) {
            return false;
        }
        $this->rehearsal->hold('shared_store', $what);

        return true;
    }
}
