<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Bulk;

/**
 * Aggregates module BulkSheetProvider tags.
 *
 * @param iterable<BulkSheetProvider> $providers
 */
final class BulkSheetCatalog
{
    /** @param iterable<BulkSheetProvider> $providers */
    public function __construct(
        private readonly iterable $providers,
    ) {
    }

    /** @return list<BulkSheet> */
    public function all(): array
    {
        $out = [];
        foreach ($this->providers as $provider) {
            $out[] = $provider->sheet();
        }
        usort($out, static fn (BulkSheet $a, BulkSheet $b): int => strcmp($a->packId, $b->packId));

        return $out;
    }

    public function get(string $packId): ?BulkSheet
    {
        foreach ($this->providers as $provider) {
            if ($provider->packId() === $packId) {
                return $provider->sheet();
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function publicList(): array
    {
        return array_map(static fn (BulkSheet $s): array => $s->toArray(), $this->all());
    }
}
