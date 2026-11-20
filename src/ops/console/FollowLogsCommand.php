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

#[AsCommand(
    name: 'captain:logs:follow',
    description: 'Follow CaptainPBX stack logs (by source or one service)',
    aliases: ['captain:logs:tail'],
)]
final class FollowLogsCommand extends Command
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
            ->addOption('service', null, InputOption::VALUE_REQUIRED, 'One service (' . $this->scope->servicesHelp() . ') — same as captain services logs')
            ->addOption('lines', null, InputOption::VALUE_REQUIRED, 'History lines before follow', '100')
            ->addOption('since', null, InputOption::VALUE_REQUIRED, 'journalctl --since (e.g. 1h, 2026-08-31)', null)
            ->addOption('no-follow', null, InputOption::VALUE_NONE, 'Print recent lines and exit')
            ->setHelp(
                "Examples:\n"
                . "  captain logs\n"
                . "  captain logs --source=voice\n"
                . "  captain logs --service=asterisk\n"
                . "  captain services logs asterisk --follow\n",
            );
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
        if ($input->getOption('no-follow')) {
            return LogsCommandHelper::runSnapshot($this->catalog, $this->runner, $resolved, $lines, $since, $output);
        }

        return LogsCommandHelper::runFollow($this->catalog, $this->runner, $resolved, $lines, $since, $output);
    }
}
