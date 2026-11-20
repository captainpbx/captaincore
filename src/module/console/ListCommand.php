<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Console;

use CaptainPbx\CaptainCore\Module\ModuleManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:modules:list', description: 'List modules, install state, and pending Database/ migrations')]
final class ListCommand extends Command
{
    public function __construct(
        private readonly ModuleManager $modules,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->modules->list() as $row) {
            $output->writeln(sprintf(
                '%-14s %-12s pkg=%s inst=%s pending=%d',
                $row['id'],
                $row['status'],
                $row['package_version'],
                $row['installed_version'] ?? '-',
                $row['pending_migrations'],
            ));
        }

        return Command::SUCCESS;
    }
}
