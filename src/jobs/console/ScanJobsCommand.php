<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs\Console;

use CaptainPbx\CaptainCore\Jobs\DueScanner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:jobs:scan', description: 'Enqueue due job schedules (does not execute handlers)')]
final class ScanJobsCommand extends Command
{
    public function __construct(
        private readonly DueScanner $scanner,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->scanner->scan();
        $output->writeln(sprintf(
            'seeded=%d enqueued=%d skipped=%d failed=%d',
            $result['seeded'],
            $result['enqueued'],
            $result['skipped'],
            $result['failed'],
        ));

        return Command::SUCCESS;
    }
}
