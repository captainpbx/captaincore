<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops\Console;

use CaptainPbx\CaptainCore\Ops\StackServiceCatalog;
use CaptainPbx\CaptainCore\Ops\StackServiceControl;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:services:restart', description: 'Restart one CaptainPBX stack service or all')]
final class RestartServicesCommand extends Command
{
    public function __construct(
        private readonly StackServiceControl $control,
        private readonly StackServiceCatalog $catalog,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('service', InputArgument::OPTIONAL, 'Service id (' . $this->catalog->helpList() . ')')
            ->addOption('all', 'a', InputOption::VALUE_NONE, 'Restart every managed stack service')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Skip confirmation for --all');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return ServiceActionHelper::run($this, $input, $output, $this->control, $this->catalog, 'restart');
    }
}
