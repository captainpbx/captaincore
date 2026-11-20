<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops\Console;

use CaptainPbx\CaptainCore\Ops\StackLogCatalog;
use CaptainPbx\CaptainCore\Ops\StackLogScope;
use CaptainPbx\CaptainCore\Ops\StackServiceCatalog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:logs:list', description: 'List CaptainPBX journal units, log files, and service→source map')]
final class ListLogsCommand extends Command
{
    public function __construct(
        private readonly StackLogCatalog $catalog,
        private readonly StackLogScope $scope,
        private readonly StackServiceCatalog $services,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('source', 's', InputOption::VALUE_REQUIRED, $this->scope->sourcesHelp(), 'all')
            ->addOption('service', null, InputOption::VALUE_REQUIRED, 'One service (' . $this->scope->servicesHelp() . ')');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        [$code, $resolved] = LogsCommandHelper::resolveOrFail($this->scope, $input, $output);
        if ($resolved === null) {
            return $code;
        }
        $output->writeln(sprintf('%s %s (log_source=%s)', $resolved['kind'], $resolved['id'], $resolved['log_source']));
        $output->writeln('units');
        foreach ($resolved['units'] as $unit) {
            $output->writeln('  ' . $unit);
        }
        $output->writeln('files');
        foreach ($this->catalog->files($resolved['log_source']) as $path) {
            $mark = is_readable($path) ? 'ok' : 'missing';
            $output->writeln(sprintf('  %-8s %s', $mark, $path));
        }
        if ($resolved['kind'] === 'source' && $resolved['id'] === 'all') {
            $output->writeln('services → log_source');
            foreach ($this->services->definitions() as $row) {
                $output->writeln(sprintf('  %-14s %-6s  %s', $row['id'], $row['log_source'], $row['unit']));
            }
            $output->writeln('tip: captain logs --service=asterisk   or   captain services logs asterisk');
        }

        return Command::SUCCESS;
    }
}
