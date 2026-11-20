<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs\Console;

use CaptainPbx\CaptainCore\Jobs\JobExecutor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Invoked by BullMQ workers to run one job instance in PHP.
 */
#[AsCommand(name: 'captain:jobs:exec', description: 'Execute one job run (worker callback)')]
final class ExecJobCommand extends Command
{
    public function __construct(
        private readonly JobExecutor $executor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('instance-id', InputArgument::REQUIRED, 'Job run id');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = (string) $input->getArgument('instance-id');
        $message = $this->executor->execute($id);
        $output->writeln($message);

        return Command::SUCCESS;
    }
}
