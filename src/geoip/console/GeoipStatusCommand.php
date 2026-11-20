<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Geoip\Console;

use CaptainPbx\CaptainCore\Ops\SystemAgent;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'captain:geoip:status',
    description: 'Show DB-IP Lite MMDB status under CAPTAIN_GEOIP_DIR / {CAPTAIN_DATADIR}/geoip',
)]
final class GeoipStatusCommand extends Command
{
    private const FILES = [
        'dbip-city-lite.mmdb',
        'dbip-asn-lite.mmdb',
        'dbip-country-lite.mmdb',
    ];

    public function __construct(
        private readonly SystemAgent $agent,
        private readonly string $geoipDir = '/var/lib/captainpbx/geoip',
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setHelp(
            "Reports whether DB-IP Lite databases are present.\n\n"
            . "Friendly forms:\n"
            . "  captain geoip status\n"
            . "  captain geoip:status\n\n"
            . "Uses system-agent geoip.status when available; otherwise checks the filesystem.",
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->agent->available()) {
            $result = $this->agent->call('geoip.status');
            if ($result->ok) {
                $this->renderStatus($output, $result->data);

                return Command::SUCCESS;
            }
            $output->writeln('<comment>system-agent: ' . ($result->error ?? 'unavailable') . ' — falling back to filesystem</comment>');
        }

        $this->renderStatus($output, $this->filesystemStatus());

        return Command::SUCCESS;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderStatus(OutputInterface $output, array $data): void
    {
        $ready = ($data['ready'] ?? false) === true;
        $dir = (string) ($data['dir'] ?? $this->geoipDir);
        $output->writeln(sprintf('dir: %s', $dir));
        $output->writeln(sprintf('ready: %s', $ready ? 'yes' : 'no'));
        $files = $data['files'] ?? [];
        if (!is_array($files)) {
            $files = [];
        }
        foreach (self::FILES as $name) {
            $info = $files[$name] ?? null;
            if (!is_array($info)) {
                $output->writeln(sprintf('  %s: missing', $name));
                continue;
            }
            $present = ($info['present'] ?? false) === true && (int) ($info['size'] ?? 0) > 0;
            if (!$present) {
                $output->writeln(sprintf('  %s: missing', $name));
                continue;
            }
            $output->writeln(sprintf(
                '  %s: %s bytes, mtime %s',
                $name,
                number_format((int) ($info['size'] ?? 0)),
                (string) ($info['mtime'] ?? '?'),
            ));
        }
        if (!$ready) {
            $output->writeln('<comment>Run: captain geoip update</comment>');
        }
    }

    /**
     * @return array{ready:bool,dir:string,files:array<string,array<string,mixed>>}
     */
    private function filesystemStatus(): array
    {
        $dir = rtrim($this->geoipDir, '/');
        $files = [];
        foreach (self::FILES as $name) {
            $path = $dir . '/' . $name;
            if (@is_file($path)) {
                $mtime = @filemtime($path);
                $files[$name] = [
                    'name' => $name,
                    'path' => $path,
                    'size' => (int) (@filesize($path) ?: 0),
                    'mtime' => $mtime !== false
                        ? gmdate('c', $mtime)
                        : null,
                    'present' => true,
                ];
            } else {
                $files[$name] = [
                    'name' => $name,
                    'path' => $path,
                    'size' => 0,
                    'mtime' => null,
                    'present' => false,
                ];
            }
        }
        $ready = (($files['dbip-city-lite.mmdb']['present'] ?? false) === true)
            && (($files['dbip-asn-lite.mmdb']['present'] ?? false) === true)
            && ((int) ($files['dbip-city-lite.mmdb']['size'] ?? 0) > 0)
            && ((int) ($files['dbip-asn-lite.mmdb']['size'] ?? 0) > 0);

        return [
            'ready' => $ready,
            'dir' => $dir,
            'files' => $files,
        ];
    }
}
