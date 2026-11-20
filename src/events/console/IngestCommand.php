<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events\Console;

use CaptainPbx\CaptainCore\Asterisk\AmiEventPump;
use CaptainPbx\CaptainCore\Events\EventManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Long-running Asterisk event worker for captain-events.service.
 *
 * Priority under load:
 * 1) Read AMI TCP → Redis Streams (never sleep without polling the socket)
 * 2) Drain queue-fact stream before CDR so ringall storms stay ahead of CEL
 * 3) Interleave pump+drain; reclaim idle pending so a crash cannot strand events
 */
#[AsCommand(name: 'captain:events:ingest', description: 'AMI socket + CEL ingest into CaptainPBX domain consumers (not on PHP-FPM)')]
final class IngestCommand extends Command
{
    private bool $running = true;

    public function __construct(
        private readonly EventManager $events,
        private readonly AmiEventPump $amiPump,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('once', null, InputOption::VALUE_NONE, 'Pump AMI once, process one batch, exit')
            ->addOption('interval', null, InputOption::VALUE_REQUIRED, 'Max idle AMI poll gap in ms when quiet (default 200)', '200');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $once = (bool) $input->getOption('once');
        $idleMs = max(50, (int) $input->getOption('interval'));

        if ($once) {
            $pump = $this->amiPump->poll(0.5);
            $result = $this->events->runOnce();
            $this->report($output, $result, $pump);

            return Command::SUCCESS;
        }

        $this->installSignalHandlers();
        $output->writeln(sprintf(
            'events ingest running (AMI→Redis→consumers; idle poll %dms)',
            $idleMs,
        ));

        while ($this->running) {
            $pumpTotals = ['read' => 0, 'stored' => 0, 'connected' => false, 'drained' => true];
            $drainTotals = [
                'processed' => 0,
                'last_id' => 0,
                'lag' => 0,
                'ami_processed' => 0,
                'ami_lag' => 0,
            ];

            // Always drain Redis first. When AMI is silent the old loop broke before
            // runOnce(), so queue joins sat in captain:ami:queue forever (empty board).
            $result = $this->events->runOnce();
            $drainTotals['processed'] += $result['processed'];
            $drainTotals['last_id'] = $result['last_id'];
            $drainTotals['lag'] = $result['lag'];
            $drainTotals['ami_processed'] += $result['ami_processed'];
            $drainTotals['ami_lag'] = $result['ami_lag'];

            // Burst: empty AMI into durable streams before/while draining consumers.
            for ($i = 0; $i < 12 && $this->running; ++$i) {
                $lagging = ($drainTotals['ami_lag'] ?? 0) > 0 || ($drainTotals['lag'] ?? 0) > 0;
                $pump = $this->amiPump->poll(0.15, $lagging ? 1000 : 500);
                $pumpTotals['read'] += $pump['read'];
                $pumpTotals['stored'] += $pump['stored'];
                $pumpTotals['connected'] = $pump['connected'];
                $pumpTotals['drained'] = $pump['drained'];
                if ($pump['drained'] && $pump['stored'] === 0 && $pump['read'] === 0 && !$lagging) {
                    break;
                }
                // After each AMI burst slice, drain consumer batches so lag does not grow forever.
                $result = $this->events->runOnce();
                $drainTotals['processed'] += $result['processed'];
                $drainTotals['last_id'] = $result['last_id'];
                $drainTotals['lag'] = $result['lag'];
                $drainTotals['ami_processed'] += $result['ami_processed'];
                $drainTotals['ami_lag'] = $result['ami_lag'];
                if ($pump['drained'] && $result['lag'] === 0 && $result['ami_lag'] === 0) {
                    break;
                }
            }

            if ($drainTotals['processed'] > 0 || $drainTotals['ami_processed'] > 0
                || $pumpTotals['stored'] > 0 || $drainTotals['lag'] > 0 || $drainTotals['ami_lag'] > 0) {
                $this->report($output, $drainTotals, $pumpTotals);
            }

            if (!$this->running) {
                break;
            }

            // Quiet: still poll AMI soon - never multi-second sleep with the socket unread.
            if ($pumpTotals['drained'] && $drainTotals['lag'] === 0 && $drainTotals['ami_lag'] === 0) {
                usleep($idleMs * 1000);
            }
        }

        $this->amiPump->disconnect();
        $output->writeln('events ingest stopped');

        return Command::SUCCESS;
    }

    /**
     * @param array{processed: int, last_id: int, lag: int, ami_processed?: int, ami_lag?: int} $result
     * @param array{read?: int, stored?: int, connected?: bool, drained?: bool} $pump
     */
    private function report(OutputInterface $output, array $result, array $pump = []): void
    {
        $output->writeln(sprintf(
            'cel_processed=%d cel_lag=%d ami_read=%d ami_stored=%d ami_processed=%d ami_lag=%d ami_up=%s drained=%s',
            $result['processed'],
            $result['lag'],
            $pump['read'] ?? 0,
            $pump['stored'] ?? 0,
            $result['ami_processed'] ?? 0,
            $result['ami_lag'] ?? 0,
            !empty($pump['connected']) ? '1' : '0',
            !empty($pump['drained']) ? '1' : '0',
        ));
    }

    private function installSignalHandlers(): void
    {
        if (!function_exists('pcntl_async_signals') || !function_exists('pcntl_signal')) {
            return;
        }
        pcntl_async_signals(true);
        $stop = function (): void {
            $this->running = false;
        };
        pcntl_signal(SIGTERM, $stop);
        pcntl_signal(SIGINT, $stop);
    }
}
