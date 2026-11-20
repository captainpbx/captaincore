<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops\Console;

use CaptainPbx\CaptainCore\Ops\StackServiceCatalog;
use CaptainPbx\CaptainCore\Ops\StackServiceControl;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'captain:services:list',
    description: 'Show CaptainPBX stack service status (friendly table)',
    aliases: ['captain:services:status'],
)]
final class ListServicesCommand extends Command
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
            ->addOption('service', 's', InputOption::VALUE_REQUIRED, 'Show one service (' . $this->catalog->helpList() . ')')
            ->setHelp(
                "Friendly forms:\n"
                . "  captain services\n"
                . "  captain services status\n"
                . "  captain services list\n\n"
                . "Also: captain services restart|stop|start [--all|SERVICE]\n"
                . "      captain services logs SERVICE [--follow]\n"
                . "      captain logs --service=SERVICE   (same log engine)\n",
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $only = $input->getOption('service');
        if (is_string($only) && $only !== '') {
            $row = $this->catalog->resolve($only);
            if ($row === null) {
                $output->writeln('<error>Unknown service.</error> Known: ' . $this->catalog->helpList());

                return Command::FAILURE;
            }
            $rows = [$this->control->statusOne($row)];
        } else {
            $rows = $this->control->statusAll();
        }

        $output->writeln('<info>CaptainPBX services</info>');
        $table = new Table($output);
        $table->setHeaders(['Service', 'Unit', 'Status', 'PID', 'Memory', 'Uptime', 'Group']);
        $failed = 0;
        foreach ($rows as $row) {
            if ($row['ok']) {
                $status = '<fg=green>' . $row['status'] . '</>';
            } elseif ($row['active'] === 'inactive') {
                $status = '<fg=yellow>' . $row['status'] . '</>';
            } else {
                $status = '<fg=red>' . $row['status'] . '</>';
            }
            $table->addRow([
                $row['label'],
                $row['id'],
                $status,
                $row['pid'],
                $row['memory'],
                $row['uptime'],
                $row['group'],
            ]);
            if (in_array($row['active'], ['failed', 'unknown'], true) || ($row['load'] === 'not-found')) {
                $failed++;
            }
        }
        $table->render();

        $running = count(array_filter($rows, static fn (array $r): bool => $r['ok']));
        $output->writeln(sprintf(
            '%d/%d running%s',
            $running,
            count($rows),
            $failed > 0 ? sprintf('  <error>(%d failed/missing)</error>', $failed) : '',
        ));

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
