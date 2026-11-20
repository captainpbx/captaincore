<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Channel;

/**
 * One published module version from the channel index.
 *
 * @phpstan-type Changelog array{summary: string, added: list<string>, fixed: list<string>, breaking: list<string>, url: ?string}
 */
final readonly class ChannelPackage
{
    /**
     * @param Changelog $changelog
     */
    public function __construct(
        public string $id,
        public string $version,
        public string $url,
        public string $sha256,
        public string $sig,
        public string $minCoreVersion,
        public string $minAgentVersion,
        public array $changelog,
        /** Shown for modules not yet on the appliance (older indexes leave these empty). */
        public string $name = '',
        public string $description = '',
        /** @var list<string> */
        public array $depends = [],
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(string $id, array $row): self
    {
        $changelog = $row['changelog'] ?? [];
        if (!is_array($changelog)) {
            $changelog = [];
        }
        $sections = $changelog['sections'] ?? [];
        if (!is_array($sections)) {
            $sections = [];
        }

        return new self(
            $id,
            Semver::normalize((string) ($row['version'] ?? '0.0.0')),
            (string) ($row['url'] ?? ''),
            strtolower((string) ($row['sha256'] ?? '')),
            (string) ($row['sig'] ?? ''),
            Semver::normalize((string) ($row['min_core_version'] ?? '1.0.0')),
            Semver::normalize((string) ($row['min_agent_version'] ?? '1.0.0')),
            [
                'summary' => (string) ($changelog['summary'] ?? ''),
                'added' => self::stringList($sections['added'] ?? $changelog['added'] ?? []),
                'fixed' => self::stringList($sections['fixed'] ?? $changelog['fixed'] ?? []),
                'breaking' => self::stringList($sections['breaking'] ?? $changelog['breaking'] ?? []),
                'url' => isset($changelog['url']) && is_string($changelog['url']) && $changelog['url'] !== ''
                    ? $changelog['url']
                    : null,
            ],
            (string) ($row['name'] ?? ''),
            (string) ($row['description'] ?? ''),
            self::stringList($row['depends'] ?? []),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'url' => $this->url,
            'sha256' => $this->sha256,
            'sig' => $this->sig,
            'min_core_version' => $this->minCoreVersion,
            'min_agent_version' => $this->minAgentVersion,
            'changelog' => $this->changelog,
        ] + array_filter([
            // Only written when known, so existing index entries stay byte-for-byte the same.
            'name' => $this->name,
            'description' => $this->description,
            'depends' => $this->depends,
        ], static fn (mixed $v): bool => $v !== '' && $v !== []);
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $row) {
            if (is_string($row) && $row !== '') {
                $out[] = $row;
            }
        }

        return $out;
    }
}
