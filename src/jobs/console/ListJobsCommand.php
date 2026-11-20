<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs\Console;

use CaptainPbx\CaptainCore\Jobs\JobTypeCatalog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:jobs:list', description: 'List Captain Core job types (platform + modules)')]
final class ListJobsCommand extends Command
{
    public function __construct(
        private readonly JobTypeCatalog $catalog,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->catalog->all() as $type) {
            $output->writeln(sprintf(
                '%-20s module=%-12s platform=%s schedule=%s timeout=%ds  %s',
                $type->id,
                $type->module,
                $type->platformOnly ? 'yes' : 'no',
                $type->defaultSchedule,
                $type->timeoutSeconds,
                $type->description,
            ));
        }

        return Command::SUCCESS;
    }
}
