<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Console;

use CaptainPbx\CaptainCore\Module\ModuleManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:modules:enable', description: 'Enable an installed module (nav + API)')]
final class EnableCommand extends Command
{
    public function __construct(
        private readonly ModuleManager $modules,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'module.json id');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = (string) $input->getArgument('id');
        $this->modules->enable($id);
        $output->writeln('enabled ' . $id);

        return Command::SUCCESS;
    }
}
