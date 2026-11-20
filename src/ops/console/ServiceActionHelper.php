<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops\Console;

use CaptainPbx\CaptainCore\Ops\StackServiceCatalog;
use CaptainPbx\CaptainCore\Ops\StackServiceControl;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

/** Shared start/stop/restart execution for Captain services commands. */
final class ServiceActionHelper
{
    public static function run(
        Command $command,
        InputInterface $input,
        OutputInterface $output,
        StackServiceControl $control,
        StackServiceCatalog $catalog,
        string $action,
    ): int {
        $all = (bool) $input->getOption('all');
        $service = $input->getArgument('service');
        $service = is_string($service) ? trim($service) : '';

        if ($all && $service !== '') {
            $output->writeln('<error>Pass either --all or a service name, not both.</error>');

            return Command::FAILURE;
        }
        if (!$all && $service === '') {
            $output->writeln('<error>Specify a service or --all.</error>');
            $output->writeln('Known: ' . $catalog->helpList());

            return Command::FAILURE;
        }

        if ($all) {
            if (!$input->getOption('yes') && $input->isInteractive()) {
                $helper = $command->getHelper('question');
                $q = new ConfirmationQuestion(
                    sprintf('<question>%s ALL managed CaptainPBX services? [y/N]</question> ', strtoupper($action)),
                    false,
                );
                if (!$helper->ask($input, $output, $q)) {
                    $output->writeln('Cancelled.');

                    return Command::SUCCESS;
                }
            }
            if ($action === 'stop') {
                $output->writeln('<comment>Note: system-agent is left running so you can start services again.</comment>');
            }
            $failed = 0;
            foreach ($control->actAll($action) as $row) {
                if ($row['ok']) {
                    $output->writeln(sprintf('<info>✓</info> %-14s %s', $row['id'], $row['message']));
                } else {
                    $failed++;
                    $output->writeln(sprintf('<error>✗</error> %-14s %s', $row['id'], $row['error'] ?? 'failed'));
                }
            }

            return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
        }

        $result = $control->act($action, $service);
        if ($result['ok']) {
            $output->writeln('<info>' . $result['message'] . '</info>');

            return Command::SUCCESS;
        }
        $output->writeln('<error>' . ($result['error'] ?? 'failed') . '</error>');

        return Command::FAILURE;
    }
}
