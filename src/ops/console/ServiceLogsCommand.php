<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops\Console;

use CaptainPbx\CaptainCore\Ops\ExternalCommandRunner;
use CaptainPbx\CaptainCore\Ops\StackLogCatalog;
use CaptainPbx\CaptainCore\Ops\StackLogScope;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'captain:services:logs',
    description: 'Show or follow logs for one CaptainPBX stack service (same engine as captain logs --service)',
)]
final class ServiceLogsCommand extends Command
{
    public function __construct(
        private readonly StackLogCatalog $catalog,
        private readonly StackLogScope $scope,
        private readonly ExternalCommandRunner $runner,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('service', InputArgument::REQUIRED, 'Service id (' . $this->scope->servicesHelp() . ')')
            ->addOption('follow', 'f', InputOption::VALUE_NONE, 'Follow (live tail)')
            ->addOption('lines', null, InputOption::VALUE_REQUIRED, 'History lines', '100')
            ->addOption('since', null, InputOption::VALUE_REQUIRED, 'journalctl --since', null)
            ->setHelp(
                "Same log catalog as captain logs:\n"
                . "  captain services logs asterisk --follow\n"
                . "  captain logs --service=asterisk\n"
                . "  captain logs --source=voice\n",
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = (string) $input->getArgument('service');
        try {
            $resolved = $this->scope->resolve(null, $name);
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
        $lines = max(1, (int) $input->getOption('lines'));
        $since = $input->getOption('since');
        $since = is_string($since) && $since !== '' ? $since : null;
        if ($input->getOption('follow')) {
            return LogsCommandHelper::runFollow($this->catalog, $this->runner, $resolved, $lines, $since, $output);
        }

        return LogsCommandHelper::runSnapshot($this->catalog, $this->runner, $resolved, $lines, $since, $output);
    }
}
