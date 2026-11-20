<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Read appliance stack logs for Insights → Logs (platform).
 * Prefer System Agent; fall back to allowlisted readable files only (no journalctl from FPM).
 */
final class StackLogAccess
{
    public function __construct(
        private readonly SystemAgent $agent,
        private readonly StackLogCatalog $catalog,
    ) {
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public function sources(): array
    {
        $labels = [
            'all' => 'All stack',
            'voice' => 'Voice (Asterisk)',
            'web' => 'Web (Nginx / PHP)',
            'auth' => 'Auth / access',
            'jobs' => 'Jobs / scheduler',
            'events' => 'Asterisk events ingest',
            'db' => 'MariaDB',
            'redis' => 'Redis',
            'mail' => 'Mail',
            'agent' => 'System agent',
        ];
        $out = [];
        foreach (StackLogCatalog::SOURCES as $id) {
            $out[] = ['id' => $id, 'label' => $labels[$id] ?? $id];
        }

        return $out;
    }

    /**
     * @return array{source: string, lines: list<string>, units: list<string>, files: list<string>, via: string}
     */
    public function tail(string $source, int $lines = 200, string $query = ''): array
    {
        $source = $this->catalog->normalizeSource($source);
        $lines = max(20, min(2000, $lines));
        $query = trim($query);

        if ($this->agent->available()) {
            $result = $this->agent->call('logs.tail', [
                'source' => $source,
                'lines' => $lines,
                'q' => $query,
            ]);
            if ($result->ok) {
                $raw = $result->data['lines'] ?? [];
                $list = [];
                if (is_array($raw)) {
                    foreach ($raw as $line) {
                        if (is_string($line) && $line !== '') {
                            $list[] = $line;
                        }
                    }
                }

                return [
                    'source' => $source,
                    'lines' => $list,
                    'units' => array_values(array_map('strval', $result->data['units'] ?? $this->catalog->units($source))),
                    'files' => array_values(array_map('strval', $result->data['files'] ?? [])),
                    'via' => 'agent',
                ];
            }
        }

        return $this->tailLocalFiles($source, $lines, $query);
    }

    /**
     * @return array{filename: string, content: string, via: string}
     */
    public function download(string $source, int $lines = 5000): array
    {
        $source = $this->catalog->normalizeSource($source);
        $lines = max(100, min(20000, $lines));

        if ($this->agent->available()) {
            $result = $this->agent->call('logs.download', [
                'source' => $source,
                'lines' => $lines,
            ]);
            if ($result->ok && isset($result->data['content']) && is_string($result->data['content'])) {
                return [
                    'filename' => (string) ($result->data['filename'] ?? 'captain-' . $source . '.log'),
                    'content' => $result->data['content'],
                    'via' => 'agent',
                ];
            }
        }

        $tail = $this->tailLocalFiles($source, $lines, '');
        $body = implode("\n", $tail['lines']) . "\n";

        return [
            'filename' => 'captain-' . $source . '.log',
            'content' => $body,
            'via' => 'files',
        ];
    }

    /**
     * @return array{source: string, lines: list<string>, units: list<string>, files: list<string>, via: string}
     */
    private function tailLocalFiles(string $source, int $lines, string $query): array
    {
        $files = $this->catalog->readableFiles($source);
        $collected = [];
        foreach ($files as $path) {
            $chunk = @file($path, FILE_IGNORE_NEW_LINES);
            if (!is_array($chunk)) {
                continue;
            }
            foreach ($chunk as $line) {
                $collected[] = '[' . basename($path) . '] ' . $line;
            }
        }
        if ($collected === []) {
            $collected[] = '# No readable log files for source=' . $source
                . ' (System Agent unavailable; journal units need agent).';
        }
        if (count($collected) > $lines) {
            $collected = array_slice($collected, -$lines);
        }
        if ($query !== '') {
            $needle = mb_strtolower($query);
            $collected = array_values(array_filter(
                $collected,
                static fn (string $line): bool => str_contains(mb_strtolower($line), $needle),
            ));
        }

        return [
            'source' => $source,
            'lines' => $collected,
            'units' => $this->catalog->units($source),
            'files' => $files,
            'via' => 'files',
        ];
    }
}
