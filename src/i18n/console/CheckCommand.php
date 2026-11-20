<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\I18n\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'i18n:check', description: 'Validate JSON catalogs (syntax, placeholders, extra/missing keys)')]
final class CheckCommand extends Command
{
    public function __construct(
        private readonly string $captaincoreI18nDir,
        private readonly string $modulesDirectory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('strict', null, InputOption::VALUE_NONE, 'Fail when a locale file is missing keys from en.json');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $strict = (bool) $input->getOption('strict');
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
        $errors = 0;
        $warnings = 0;
        foreach ($dirs as $dir) {
            $enFile = $dir . '/en.json';
            if (!is_file($enFile)) {
                $output->writeln('<error>missing ' . $enFile . '</error>');
                $errors++;
                continue;
            }
            $en = $this->load($enFile, $output, $errors);
            if ($en === null) {
                continue;
            }
            foreach (glob($dir . '/*.json') ?: [] as $file) {
                $base = basename($file);
                if ($base === 'locales.json') {
                    continue;
                }
                $data = $this->load($file, $output, $errors);
                if ($data === null) {
                    continue;
                }
                if ($base === 'en.json') {
                    continue;
                }
                foreach ($data as $key => $value) {
                    if (!array_key_exists($key, $en)) {
                        $output->writeln('<comment>extra ' . $file . ' ' . $key . '</comment>');
                        $warnings++;
                        continue;
                    }
                    $enPh = $this->placeholders($en[$key]);
                    $ph = $this->placeholders($value);
                    if ($enPh !== $ph) {
                        $output->writeln('<error>placeholders ' . $file . ' ' . $key . '</error>');
                        $errors++;
                    }
                }
                $missing = array_diff(array_keys($en), array_keys($data));
                foreach ($missing as $key) {
                    $output->writeln('<comment>missing ' . $file . ' ' . $key . '</comment>');
                    $warnings++;
                    if ($strict) {
                        $errors++;
                    }
                }
            }
        }
        $output->writeln('i18n check: ' . $errors . ' error(s), ' . $warnings . ' warning(s)');

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @return array<string, string>|null
     */
    private function load(string $file, OutputInterface $output, int &$errors): ?array
    {
        $raw = @file_get_contents($file);
        if ($raw === false) {
            $output->writeln('<error>unreadable ' . $file . '</error>');
            $errors++;

            return null;
        }
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $output->writeln('<error>json ' . $file . ': ' . $e->getMessage() . '</error>');
            $errors++;

            return null;
        }
        if (!is_array($decoded)) {
            $output->writeln('<error>json ' . $file . ': object required</error>');
            $errors++;

            return null;
        }
        $out = [];
        foreach ($decoded as $key => $value) {
            if (!is_string($key) || $key === '' || !is_string($value)) {
                $output->writeln('<error>flat-string ' . $file . ' ' . (is_string($key) ? $key : '?') . '</error>');
                $errors++;
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $value): array
    {
        preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $value, $m);
        $names = $m[1] ?? [];
        sort($names);

        return array_values($names);
    }
}
