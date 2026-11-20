<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Geoip\Console;

use CaptainPbx\CaptainCore\Ops\SystemAgent;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'captain:geoip:update',
    description: 'Download or refresh DB-IP Lite MMDB files via system-agent',
)]
final class GeoipUpdateCommand extends Command
{
    public function __construct(
        private readonly SystemAgent $agent,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Re-download even when files already exist')
            ->setHelp(
                "Calls system-agent geoip.install (DB-IP Lite City + ASN + Country).\n"
                . "Distinct from firewall geo.refresh (country CIDR packs).\n\n"
                . "Friendly forms:\n"
                . "  captain geoip update\n"
                . "  captain geoip update --force\n",
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->agent->available()) {
            $output->writeln('<error>system-agent socket is not available — start captain-system-agent, then retry.</error>');
            $output->writeln('<comment>Offline: place .mmdb files in {CAPTAIN_DATADIR}/geoip/ (or CAPTAIN_GEOIP_DIR) and run captain geoip status.</comment>');

            return Command::FAILURE;
        }

        $force = $input->getOption('force') === true;
        $output->writeln($force ? 'Downloading GeoIP databases (force)…' : 'Ensuring GeoIP databases…');
        $result = $this->agent->call('geoip.install', ['force' => $force]);
        if (!$result->ok) {
            $output->writeln('<error>' . ($result->error ?? 'geoip.install failed') . '</error>');
            if ($result->message !== '') {
                $output->writeln($result->message);
            }

            return Command::FAILURE;
        }

        $output->writeln('<info>' . ($result->message !== '' ? $result->message : 'geoip ready') . '</info>');
        $status = $result->data['status'] ?? null;
        if (is_array($status)) {
            $ready = ($status['ready'] ?? false) === true;
            $output->writeln(sprintf('ready: %s', $ready ? 'yes' : 'no'));
        }

        return Command::SUCCESS;
    }
}
