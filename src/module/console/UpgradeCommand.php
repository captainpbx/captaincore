<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Console;

use CaptainPbx\CaptainCore\Module\ModuleManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:modules:upgrade', description: 'Apply pending Database/ migrations for one installed module')]
final class UpgradeCommand extends Command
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
        $result = $this->modules->upgrade($id);
        $output->writeln(sprintf('upgraded %s applied=%d', $id, $result['applied']));

        return Command::SUCCESS;
    }
}
