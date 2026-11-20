<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

use RuntimeException;
use Throwable;

/**
 * Export/import multiple packs into a workspace directory with manifest.
 */
final class DataPackOrchestrator
{
    public function __construct(
        private readonly DataPackCatalog $catalog,
    ) {
    }

    /**
     * @param list<string>|null $packIds
     * @param callable(string, array<string, mixed>): void|null $onProgress
     * @return array{manifest: array<string, mixed>, root: string}
     */
    public function exportToDirectory(
        string $root,
        ExportOptions $options,
        ?array $packIds = null,
        string $kind = 'bulk_export',
        ?callable $onProgress = null,
    ): array {
        if (!is_dir($root) && !mkdir($root, 0750, true) && !is_dir($root)) {
            throw new RuntimeException('Cannot create export root');
        }
        $packs = [];
        foreach ($this->catalog->resolve($packIds) as $pack) {
            if (in_array(DataPackCapability::EXPORT, $pack->capabilities(), true)) {
                $packs[] = $pack;
            }
        }
        $total = count($packs);
        $ids = array_map(static fn (DataPackContributor $p): string => $p->id(), $packs);
        $onProgress && $onProgress('exporting', [
            'event' => 'export_start',
            'message' => sprintf('Exporting %d pack(s): %s', $total, $ids === [] ? '(none)' : implode(', ', $ids)),
            'pack_count' => $total,
            'pack_ids' => $ids,
            'scope' => $options->scope,
            'since' => $options->since,
            'include_secrets' => $options->includeSecrets,
        ]);

        $packMeta = [];
        $index = 0;
        foreach ($packs as $pack) {
            $index++;
            $estimate = $pack->estimate($options);
            $est = $estimate->toArray();
            $onProgress && $onProgress('exporting', [
                'event' => 'pack_start',
                'message' => sprintf(
                    'Export start %d/%d · %s (%s)%s',
                    $index,
                    $total,
                    $pack->id(),
                    $pack->label(),
                    $this->estimateSuffix($est),
                ),
                'pack_id' => $pack->id(),
                'label' => $pack->label(),
                'index' => $index,
                'total' => $total,
                'estimate' => $est,
            ]);
            $dir = $root . '/packs/' . $pack->id();
            $sink = new PackSink($dir);
            $sink->writeJson('pack.json', [
                'id' => $pack->id(),
                'label' => $pack->label(),
                'priority' => $pack->priority(),
                'estimate' => $est,
            ]);
            $started = hrtime(true);
            try {
                $pack->export($sink, $options->withProgress($this->packProgress($onProgress, 'exporting', $pack)));
            } catch (Throwable $e) {
                $ms = (int) ((hrtime(true) - $started) / 1_000_000);
                $onProgress && $onProgress('exporting', [
                    'event' => 'pack_failed',
                    'message' => sprintf(
                        'Export FAILED %d/%d · %s (%s) after %dms: %s',
                        $index,
                        $total,
                        $pack->id(),
                        $pack->label(),
                        $ms,
                        $e->getMessage(),
                    ),
                    'pack_id' => $pack->id(),
                    'label' => $pack->label(),
                    'index' => $index,
                    'total' => $total,
                    'duration_ms' => $ms,
                    'error' => $e->getMessage(),
                ]);
                throw new RuntimeException(
                    sprintf('DataPack export failed for %s (%s): %s', $pack->id(), $pack->label(), $e->getMessage()),
                    0,
                    $e,
                );
            }
            $ms = (int) ((hrtime(true) - $started) / 1_000_000);
            $bytes = $this->directoryBytes($dir);
            $onProgress && $onProgress('exporting', [
                'event' => 'pack_done',
                'message' => sprintf(
                    'Export done %d/%d · %s (%s) in %dms · %s%s',
                    $index,
                    $total,
                    $pack->id(),
                    $pack->label(),
                    $ms,
                    $this->formatBytes($bytes),
                    $this->estimateSuffix($est),
                ),
                'pack_id' => $pack->id(),
                'label' => $pack->label(),
                'index' => $index,
                'total' => $total,
                'duration_ms' => $ms,
                'bytes' => $bytes,
                'estimate' => $est,
            ]);
            $packMeta[] = [
                'id' => $pack->id(),
                'label' => $pack->label(),
                'priority' => $pack->priority(),
                'estimate' => $est,
                'bytes' => $bytes,
                'duration_ms' => $ms,
            ];
        }
        $manifest = [
            'kind' => $kind,
            'created_at' => gmdate('c'),
            'scope' => $options->scope,
            'tenant_id' => $options->tenantId,
            'include_secrets' => $options->includeSecrets,
            'packs' => $packMeta,
        ];
        file_put_contents($root . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
        file_put_contents($root . '/COMPLETE', gmdate('c') . "\n");
        $onProgress && $onProgress('finalizing', [
            'event' => 'export_complete',
            'message' => sprintf('Export finished · %d pack(s) written to workspace', count($packMeta)),
            'packs' => count($packMeta),
        ]);

        return ['manifest' => $manifest, 'root' => $root];
    }

    /**
     * @param callable(string, array<string, mixed>): void|null $onProgress
     * @return array{reports: array<string, array<string, mixed>>, manifest: array<string, mixed>}
     */
    public function importFromDirectory(
        string $root,
        ImportOptions $options,
        ?array $packIds = null,
        ?callable $onProgress = null,
    ): array {
        if (!is_file($root . '/COMPLETE') && !is_file($root . '/manifest.json')) {
            throw new RuntimeException('Import archive missing COMPLETE/manifest');
        }
        $manifest = [];
        if (is_file($root . '/manifest.json')) {
            $manifest = json_decode((string) file_get_contents($root . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        }
        $available = [];
        foreach ($manifest['packs'] ?? [] as $row) {
            if (is_array($row) && isset($row['id'])) {
                $available[(string) $row['id']] = true;
            }
        }
        if ($available === []) {
            foreach (glob($root . '/packs/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $available[basename($dir)] = true;
            }
        }
        $packs = [];
        foreach ($this->catalog->resolve($packIds) as $pack) {
            if (!isset($available[$pack->id()])) {
                continue;
            }
            if (!in_array(DataPackCapability::IMPORT, $pack->capabilities(), true)) {
                continue;
            }
            $packs[] = $pack;
        }
        $total = count($packs);
        $ids = array_map(static fn (DataPackContributor $p): string => $p->id(), $packs);
        $onProgress && $onProgress('importing', [
            'event' => 'import_start',
            'message' => sprintf(
                'Importing %d pack(s) (mode=%s, scope=%s): %s',
                $total,
                $options->mode,
                $options->scope,
                $ids === [] ? '(none)' : implode(', ', $ids),
            ),
            'pack_count' => $total,
            'pack_ids' => $ids,
            'mode' => $options->mode,
            'scope' => $options->scope,
        ]);

        $reports = [];
        $index = 0;
        foreach ($packs as $pack) {
            $index++;
            $onProgress && $onProgress('importing', [
                'event' => 'pack_start',
                'message' => sprintf('Import start %d/%d · %s (%s)', $index, $total, $pack->id(), $pack->label()),
                'pack_id' => $pack->id(),
                'label' => $pack->label(),
                'index' => $index,
                'total' => $total,
            ]);
            $source = new PackSource($root . '/packs/' . $pack->id());
            $started = hrtime(true);
            try {
                $report = $pack->import($source, $options->withProgress($this->packProgress($onProgress, 'importing', $pack)));
            } catch (Throwable $e) {
                $ms = (int) ((hrtime(true) - $started) / 1_000_000);
                $onProgress && $onProgress('importing', [
                    'event' => 'pack_failed',
                    'message' => sprintf(
                        'Import FAILED %d/%d · %s (%s) after %dms: %s',
                        $index,
                        $total,
                        $pack->id(),
                        $pack->label(),
                        $ms,
                        $e->getMessage(),
                    ),
                    'pack_id' => $pack->id(),
                    'label' => $pack->label(),
                    'index' => $index,
                    'total' => $total,
                    'duration_ms' => $ms,
                    'error' => $e->getMessage(),
                ]);
                throw new RuntimeException(
                    sprintf('DataPack import failed for %s (%s): %s', $pack->id(), $pack->label(), $e->getMessage()),
                    0,
                    $e,
                );
            }
            $ms = (int) ((hrtime(true) - $started) / 1_000_000);
            $reportArr = $report->toArray();
            $reports[$pack->id()] = $reportArr;
            $onProgress && $onProgress('importing', [
                'event' => 'pack_done',
                'message' => sprintf(
                    'Import done %d/%d · %s (%s) in %dms · inserted=%d updated=%d skipped=%d%s',
                    $index,
                    $total,
                    $pack->id(),
                    $pack->label(),
                    $ms,
                    (int) ($reportArr['inserted'] ?? 0),
                    (int) ($reportArr['updated'] ?? 0),
                    (int) ($reportArr['skipped'] ?? 0),
                    $this->reportIssuesSuffix($reportArr),
                ),
                'pack_id' => $pack->id(),
                'label' => $pack->label(),
                'index' => $index,
                'total' => $total,
                'duration_ms' => $ms,
                'report' => $reportArr,
            ]);
        }
        $onProgress && $onProgress('importing', [
            'event' => 'import_complete',
            'message' => sprintf('Import finished · %d pack(s)', count($reports)),
            'packs' => count($reports),
        ]);

        return ['reports' => $reports, 'manifest' => $manifest];
    }

    /**
     * @return array{ok: bool, reports: array<string, array<string, mixed>>}
     */
    public function verifyDirectory(string $root, ?array $packIds = null): array
    {
        $packs = $this->catalog->resolve($packIds);
        $reports = [];
        $ok = is_file($root . '/COMPLETE') || is_file($root . '/manifest.json');
        foreach ($packs as $pack) {
            $dir = $root . '/packs/' . $pack->id();
            if (!is_dir($dir)) {
                continue;
            }
            $report = $pack->verify(new PackSource($dir));
            $reports[$pack->id()] = $report->toArray();
            $ok = $ok && $report->ok;
        }

        return ['ok' => $ok, 'reports' => $reports];
    }

    /**
     * @param callable(string, array<string, mixed>): void|null $onProgress
     */
    private function packProgress(?callable $onProgress, string $phase, DataPackContributor $pack): ?DataPackProgress
    {
        if ($onProgress === null) {
            return null;
        }

        return new CallbackDataPackProgress(
            static function (string $message, array $context) use ($onProgress, $phase, $pack): void {
                $onProgress($phase, [
                    'event' => 'pack_detail',
                    'message' => $message,
                    'pack_id' => $pack->id(),
                    'label' => $pack->label(),
                    ...$context,
                ]);
            },
        );
    }

    /** @param array{rows?: int, bytes?: int, summary?: string} $est */
    private function estimateSuffix(array $est): string
    {
        $parts = [];
        if (!empty($est['rows'])) {
            $parts[] = ((int) $est['rows']) . ' rows';
        }
        if (!empty($est['summary'])) {
            $parts[] = (string) $est['summary'];
        }
        if ($parts === []) {
            return '';
        }

        return ' · ' . implode(' · ', array_unique($parts));
    }

    /** @param array<string, mixed> $report */
    private function reportIssuesSuffix(array $report): string
    {
        $errors = is_array($report['errors'] ?? null) ? $report['errors'] : [];
        $warnings = is_array($report['warnings'] ?? null) ? $report['warnings'] : [];
        $parts = [];
        if ($errors !== []) {
            $parts[] = 'errors=' . count($errors) . ' (' . implode('; ', array_map('strval', array_slice($errors, 0, 3))) . ')';
        }
        if ($warnings !== []) {
            $parts[] = 'warnings=' . count($warnings);
        }

        return $parts === [] ? '' : ' · ' . implode(' · ', $parts);
    }

    private function directoryBytes(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $bytes = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile()) {
                $bytes += (int) $file->getSize();
            }
        }

        return $bytes;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1024 * 1024) {
            return sprintf('%.1f KB', $bytes / 1024);
        }
        if ($bytes < 1024 * 1024 * 1024) {
            return sprintf('%.1f MB', $bytes / (1024 * 1024));
        }

        return sprintf('%.2f GB', $bytes / (1024 * 1024 * 1024));
    }
}
