<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Channel;

use InvalidArgumentException;
use JsonException;

final readonly class ChannelIndex
{
    /**
     * @param array<string, array{current: ChannelPackage, previous: ?ChannelPackage}> $modules
     */
    public function __construct(
        public int $schemaVersion,
        public string $publishedAt,
        public array $modules,
    ) {
    }

    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Channel index is not valid JSON', 0, $e);
        }
        if (!is_array($data)) {
            throw new InvalidArgumentException('Channel index must be an object');
        }

        return self::fromArray($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $modules = [];
        $raw = $data['modules'] ?? [];
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Channel index modules must be an object');
        }
        foreach ($raw as $id => $row) {
            if (!is_string($id) || $id === '' || !is_array($row)) {
                continue;
            }
            $currentRaw = $row['current'] ?? null;
            if (!is_array($currentRaw)) {
                continue;
            }
            $previous = null;
            if (isset($row['previous']) && is_array($row['previous'])) {
                $previous = ChannelPackage::fromArray($id, $row['previous']);
            }
            $modules[$id] = [
                'current' => ChannelPackage::fromArray($id, $currentRaw),
                'previous' => $previous,
            ];
        }

        return new self(
            (int) ($data['schema_version'] ?? 1),
            (string) ($data['published_at'] ?? ''),
            $modules,
        );
    }

    public function current(string $id): ?ChannelPackage
    {
        return $this->modules[$id]['current'] ?? null;
    }

    public function previous(string $id): ?ChannelPackage
    {
        return $this->modules[$id]['previous'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $modules = [];
        foreach ($this->modules as $id => $pair) {
            $modules[$id] = [
                'current' => $pair['current']->toArray(),
                'previous' => $pair['previous']?->toArray(),
            ];
        }

        return [
            'schema_version' => $this->schemaVersion,
            'published_at' => $this->publishedAt,
            'channel' => 'v1',
            'modules' => $modules,
        ];
    }
}
