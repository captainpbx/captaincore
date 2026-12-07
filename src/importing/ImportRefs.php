<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

final class ImportRefs
{
    /** @var array<string, string> */
    private array $ids = [];

    public function put(string $ref, string $captainId): void
    {
        $this->ids[$ref] = $captainId;
    }

    public function get(string $ref): ?string
    {
        return $this->ids[$ref] ?? null;
    }

    public function require(string $ref): string
    {
        $id = $this->get($ref);
        if ($id === null || $id === '') {
            throw new \RuntimeException('Unresolved import ref');
        }

        return $id;
    }

    /**
     * @return array{ref: string}
     */
    public static function deferred(string $ref): array
    {
        return ['ref' => $ref];
    }

    public function isDeferred(mixed $value): bool
    {
        return is_array($value) && isset($value['ref']) && is_string($value['ref']) && $value['ref'] !== '';
    }

    /** @return array<string, string> */
    public function all(): array
    {
        return $this->ids;
    }
}
