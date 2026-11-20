<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs\Console;

use CaptainPbx\CaptainCore\Jobs\JobRepository;
use CaptainPbx\CaptainCore\Jobs\JobTypeCatalog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:jobs:status', description: 'Show job schedules and recent runs')]
final class StatusJobsCommand extends Command
{
    public function __construct(
        private readonly JobRepository $jobs,
        private readonly JobTypeCatalog $catalog,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->catalog->all() as $type) {
            $output->writeln(sprintf(
                'type %-16s timeout=%ds skip=%s auto=%s  %s',
                $type->id,
                $type->timeoutSeconds,
                $type->skipIfRunning ? 'yes' : 'no',
                $type->autoSchedule ? 'yes' : 'no',
                $type->description,
            ));
        }
        foreach ($this->jobs->schedules()->all() as $row) {
            $output->writeln(sprintf(
                'sched %s type=%s next=%s enabled=%s',
                $row['id'],
                $row['type_id'],
                $row['next_run_at'] ?? '',
                ((int) ($row['enabled'] ?? 0)) === 1 ? 'yes' : 'no',
            ));
        }
        foreach ($this->jobs->recentRuns(10) as $run) {
            $output->writeln(sprintf(
                'run   %s type=%s status=%s %s',
                $run['id'],
                $run['type_id'],
                $run['status'],
                $run['message'] ?? '',
            ));
        }

        return Command::SUCCESS;
    }
}
