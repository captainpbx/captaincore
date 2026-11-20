<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\I18n\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'i18n:sync', description: 'Copy missing keys from each en.json into other locale files')]
final class SyncCommand extends Command
{
    public function __construct(
        private readonly string $captaincoreI18nDir,
        private readonly string $modulesDirectory,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dirs = [rtrim($this->captaincoreI18nDir, '/')];
        $i18nDirs = [];
        foreach (captain_module_dirs_in($this->modulesDirectory) as $moduleDir) {
            if (is_dir($moduleDir . '/i18n')) {
                $i18nDirs[] = $moduleDir . '/i18n';
            }
        }
        foreach ($i18nDirs as $dir) {
            $dirs[] = $dir;
        }
        $added = 0;
        foreach ($dirs as $dir) {
            $enFile = $dir . '/en.json';
            if (!is_file($enFile)) {
                continue;
            }
            $en = $this->load($enFile);
            foreach (glob($dir . '/*.json') ?: [] as $file) {
                $base = basename($file);
                if ($base === 'en.json' || $base === 'locales.json') {
                    continue;
                }
                $current = $this->load($file);
                $merged = $en;
                foreach ($current as $key => $value) {
                    $merged[$key] = $value;
                }
                if ($merged === $current) {
                    continue;
                }
                $missing = count($merged) - count($current);
                $added += $missing;
                file_put_contents(
                    $file,
                    json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
                );
                $output->writeln($file . ' +' . $missing);
            }
        }
        $output->writeln('synced missing keys: ' . $added);

        return Command::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function load(string $file): array
    {
        $decoded = json_decode((string) file_get_contents($file), true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $out[$key] = $value;
            }
        }

        return $out;
    }
}
