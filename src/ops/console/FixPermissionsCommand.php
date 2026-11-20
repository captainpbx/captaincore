<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops\Console;

use CaptainPbx\CaptainCore\Ops\ExternalCommandRunner;
use CaptainPbx\CaptainCore\Ops\OwnershipFixer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'captain:perms:fix',
    description: 'chown/chmod CaptainPBX stack paths (captain, asterisk, www-data, mysql, redis) — also: captain chown',
)]
final class FixPermissionsCommand extends Command
{
    public function __construct(
        private readonly OwnershipFixer $fixer,
        private readonly ExternalCommandRunner $runner,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setHelp(
            "Restores owners after someone ran as root and left root-owned files (e.g. Captain Shield desired/).\n\n"
            . "Friendly forms:\n"
            . "  captain chown\n"
            . "  captain perms fix\n"
            . "  sudo php bin/captain chown   # if sudo -n is not allowed for captain\n\n"
            . "Dry-run:\n"
            . "  captain chown check\n"
            . "  captain perms check",
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $jobs = $this->fixer->privilegedPlan();
        if ($jobs === []) {
            $output->writeln('No appliance paths found to fix.');

            return Command::SUCCESS;
        }
        if (!$this->fixer->isRoot()) {
            $output->writeln('<comment>Not root — using sudo -n. If that fails: sudo php bin/captain chown</comment>');
        }
        $failed = 0;
        foreach ($jobs as $argv) {
            $output->writeln(implode(' ', $argv));
            $stdout = [];
            $code = $this->runner->run($argv, false, $stdout);
            if ($code !== 0) {
                $failed++;
                foreach ($stdout ?? [] as $line) {
                    $output->writeln('<error>' . $line . '</error>');
                }
            }
        }
        if ($failed > 0) {
            $output->writeln(sprintf('<error>%d command(s) failed.</error>', $failed));

            return Command::FAILURE;
        }
        $output->writeln('<info>Ownership restored (captain chown / perms fix).</info>');

        return Command::SUCCESS;
    }
}
