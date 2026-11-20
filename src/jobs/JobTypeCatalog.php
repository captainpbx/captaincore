<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

/**
 * Aggregates JobTypeProvider tags for Captain and the tenant Job Runtime.
 *
 * @param iterable<JobTypeProvider> $providers
 */
final class JobTypeCatalog
{
    /** @param iterable<JobTypeProvider> $providers */
    public function __construct(
        private readonly iterable $providers,
    ) {
    }

    /** @return list<JobType> */
    public function all(): array
    {
        $out = [];
        $seen = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->jobTypes() as $type) {
                if (isset($seen[$type->id])) {
                    continue;
                }
                $seen[$type->id] = true;
                $out[] = $type;
            }
        }

        return $out;
    }

    public function get(string $id): ?JobType
    {
        foreach ($this->all() as $type) {
            if ($type->id === $id) {
                return $type;
            }
        }

        return null;
    }
}
