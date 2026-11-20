<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops\Console;

use CaptainPbx\CaptainCore\Ops\ExternalCommandRunner;
use CaptainPbx\CaptainCore\Ops\StackLogCatalog;
use CaptainPbx\CaptainCore\Ops\StackLogScope;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:logs:show', description: 'Print recent CaptainPBX stack logs (does not follow)')]
final class ShowLogsCommand extends Command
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
            ->addOption('source', 's', InputOption::VALUE_REQUIRED, $this->scope->sourcesHelp(), 'all')
            ->addOption('service', null, InputOption::VALUE_REQUIRED, 'One service (' . $this->scope->servicesHelp() . ')')
            ->addOption('lines', null, InputOption::VALUE_REQUIRED, 'History lines', '200')
            ->addOption('since', null, InputOption::VALUE_REQUIRED, 'journalctl --since', null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        [$code, $resolved] = LogsCommandHelper::resolveOrFail($this->scope, $input, $output);
        if ($resolved === null) {
            return $code;
        }
        $lines = max(1, (int) $input->getOption('lines'));
        $since = $input->getOption('since');
        $since = is_string($since) && $since !== '' ? $since : null;

        return LogsCommandHelper::runSnapshot($this->catalog, $this->runner, $resolved, $lines, $since, $output);
    }
}
