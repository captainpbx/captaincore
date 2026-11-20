<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database;

/**
 * Optional SQL logging. Bound parameter values are never written (secrets stay out of logs).
 */
final class QueryLogger
{
    /** @var list<string> */
    private array $entries = [];

    public function __construct(
        private readonly bool $enabled = false,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     */
    public function log(string $sql, array $params): void
    {
        $placeholders = count($params);
        $entry = $sql . ' [' . $placeholders . ' bound]';
        $this->entries[] = $entry;
    }

    /**
     * @return list<string>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    public function reset(): void
    {
        $this->entries = [];
    }
}
