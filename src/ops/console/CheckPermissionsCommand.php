<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops\Console;

use CaptainPbx\CaptainCore\Ops\OwnershipFixer;
use CaptainPbx\CaptainCore\Ops\StackOwnershipCatalog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'captain:perms:check',
    description: 'Show chown/chmod captain chown (perms fix) would run (dry run)',
)]
final class CheckPermissionsCommand extends Command
{
    public function __construct(
        private readonly OwnershipFixer $fixer,
        private readonly StackOwnershipCatalog $catalog,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('app-root ' . $this->catalog->appRoot());
        $output->writeln('rules (existing paths only)');
        $rules = array_merge($this->catalog->rules(), $this->catalog->optionalRules());
        foreach ($rules as $rule) {
            $state = file_exists($rule['path']) ? 'exists' : 'skip';
            $output->writeln(sprintf(
                '  %-8s %s:%s %s %s',
                $state,
                $rule['user'],
                $rule['group'],
                $rule['recursive'] ? 'recursive' : 'single',
                $rule['path'],
            ));
        }
        $output->writeln('commands');
        foreach ($this->fixer->privilegedPlan() as $argv) {
            $output->writeln('  ' . implode(' ', $argv));
        }

        return Command::SUCCESS;
    }
}
