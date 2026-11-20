<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Retention\Console;

use CaptainPbx\CaptainCore\Database\Retention\RetentionPurger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:db:purge', description: 'Delete expired CDR/CEL/audit rows in small batches (user captain)')]
final class PurgeCommand extends Command
{
    public function __construct(
        private readonly RetentionPurger $purger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->purger->policy()->enabled) {
            $output->writeln('retention_enabled=0 (nothing deleted; enable under Administration → Maintenance)');

            return Command::SUCCESS;
        }
        $deleted = $this->purger->purgeAll();
        $output->writeln(sprintf(
            'purged events=%d records=%d daily=%d audit=%d logins=%d cel=%d',
            $deleted['cdr_events'],
            $deleted['cdr_records'],
            $deleted['cdr_report_daily'],
            $deleted['audit_events'],
            $deleted['auth_login_events'],
            $deleted['cel_source'],
        ));

        return Command::SUCCESS;
    }
}
