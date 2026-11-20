<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Console;

use CaptainPbx\CaptainCore\Module\ModuleManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:modules:install', description: 'Install a module: run its Database/ migrations, then enable it')]
final class InstallCommand extends Command
{
    public function __construct(
        private readonly ModuleManager $modules,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'module.json id (e.g. extensions)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = (string) $input->getArgument('id');
        $result = $this->modules->install($id);
        $output->writeln(sprintf('installed %s applied=%d', $id, $result['applied']));

        return Command::SUCCESS;
    }
}
