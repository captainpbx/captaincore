<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Resolve what captain logs / services logs should read (source or one service).
 */
final class StackLogScope
{
    public function __construct(
        private readonly StackLogCatalog $logs,
        private readonly StackServiceCatalog $services,
    ) {
    }

    /**
     * @return array{
     *   kind: 'source'|'service',
     *   id: string,
     *   label: string,
     *   log_source: string,
     *   units: list<string>,
     *   files: list<string>
     * }
     */
    public function resolve(?string $source, ?string $service): array
    {
        $service = is_string($service) ? trim($service) : '';
        if ($service !== '') {
            $row = $this->services->resolve($service);
            if ($row === null) {
                throw new \InvalidArgumentException(
                    'Unknown service "' . $service . '". Known: ' . $this->services->helpList(),
                );
            }
            $units = [$row['unit']];
            if ($row['id'] === 'scheduler') {
                $units[] = 'captain-scheduler';
            }
            $logSource = $row['log_source'];

            return [
                'kind' => 'service',
                'id' => $row['id'],
                'label' => $row['label'],
                'log_source' => $logSource,
                'units' => $units,
                'files' => $this->logs->readableFiles($logSource),
            ];
        }

        $source = $this->logs->normalizeSource($source ?? StackLogCatalog::SOURCE_ALL);

        return [
            'kind' => 'source',
            'id' => $source,
            'label' => 'source ' . $source,
            'log_source' => $source,
            'units' => $this->logs->units($source),
            'files' => $this->logs->readableFiles($source),
        ];
    }

    public function sourcesHelp(): string
    {
        return implode('|', StackLogCatalog::SOURCES);
    }

    public function servicesHelp(): string
    {
        return $this->services->helpList();
    }
}
