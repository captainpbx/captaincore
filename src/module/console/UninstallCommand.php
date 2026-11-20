<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Console;

use CaptainPbx\CaptainCore\Module\ModuleManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:modules:uninstall', description: 'Uninstall a module: drop its tables and forget schema versions')]
final class UninstallCommand extends Command
{
    public function __construct(
        private readonly ModuleManager $modules,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'module.json id');
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Required: drop tables and data');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = (string) $input->getArgument('id');
        if (!$input->getOption('force')) {
            $output->writeln('<error>Refusing to uninstall ' . $id . ' without --force (drops tables)</error>');

            return Command::FAILURE;
        }
        $result = $this->modules->uninstall($id);
        $dropped = implode(',', $result['dropped']);
        $output->writeln(sprintf('uninstalled %s dropped=[%s] forgotten=%d', $id, $dropped, $result['forgotten']));

        return Command::SUCCESS;
    }
}
