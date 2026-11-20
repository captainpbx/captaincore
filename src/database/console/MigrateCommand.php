<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Console;

use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\Migration\MigrationLocator;
use CaptainPbx\CaptainCore\Database\Migration\MigrationRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:db:migrate', description: 'Apply Framework migrations, then Database/ files for installed modules')]
final class MigrateCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly MigrationRunner $runner,
        private readonly MigrationLocator $locator,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->connection->isConfigured()) {
            $output->writeln('<error>DATABASE_URL is not configured</error>');

            return Command::FAILURE;
        }
        if (!$this->connection->ping()) {
            $output->writeln('<error>Database is not reachable</error>');

            return Command::FAILURE;
        }

        $count = $this->runner->migrate();
        $output->writeln(sprintf('Applied %d migration(s). Driver: %s.', $count, $this->connection->driver()));
        $registered = array_fill_keys($this->runner->registeredModuleIds(), true);
        $available = [];
        foreach ($this->locator->implementedIds() as $id) {
            if (!isset($registered[$id])) {
                $available[] = $id;
            }
        }
        if ($available !== []) {
            $output->writeln('Not installed (migrate skips these): ' . implode(', ', $available));
            $output->writeln('Install with: php bin/captain.php captain:modules:install <id>');
        }

        return Command::SUCCESS;
    }
}
