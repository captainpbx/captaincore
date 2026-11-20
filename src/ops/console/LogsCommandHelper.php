<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops\Console;

use CaptainPbx\CaptainCore\Ops\ExternalCommandRunner;
use CaptainPbx\CaptainCore\Ops\StackLogCatalog;
use CaptainPbx\CaptainCore\Ops\StackLogScope;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Shared execution for captain logs show|follow and services logs. */
final class LogsCommandHelper
{
    /**
     * @return array{0: int, 1: array{kind: string, id: string, label: string, log_source: string, units: list<string>, files: list<string>}|null}
     */
    public static function resolveOrFail(
        StackLogScope $scope,
        InputInterface $input,
        OutputInterface $output,
    ): array {
        $service = $input->hasOption('service') ? $input->getOption('service') : null;
        $service = is_string($service) ? $service : null;
        $source = $input->hasOption('source') ? $input->getOption('source') : null;
        $source = is_string($source) ? $source : null;
        try {
            return [Command::SUCCESS, $scope->resolve($source, $service)];
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return [Command::FAILURE, null];
        }
    }

    /**
     * @param array{kind: string, id: string, label: string, log_source: string, units: list<string>, files: list<string>} $resolved
     */
    public static function runSnapshot(
        StackLogCatalog $catalog,
        ExternalCommandRunner $runner,
        array $resolved,
        int $lines,
        ?string $since,
        OutputInterface $output,
    ): int {
        $output->writeln(sprintf(
            '<info>CaptainPBX logs</info> %s=%s units=%s files=%d (snapshot)',
            $resolved['kind'],
            $resolved['id'],
            implode(',', $resolved['units']),
            count($resolved['files']),
        ));
        $code = $runner->run($catalog->journalctlArgv($resolved['units'], $lines, false, $since), true);
        if ($resolved['files'] !== []) {
            $fileCode = $runner->run($catalog->tailArgv($resolved['files'], $lines, false), true);
            $code = $code !== 0 ? $code : $fileCode;
        }

        return $code;
    }

    /**
     * @param array{kind: string, id: string, label: string, log_source: string, units: list<string>, files: list<string>} $resolved
     */
    public static function runFollow(
        StackLogCatalog $catalog,
        ExternalCommandRunner $runner,
        array $resolved,
        int $lines,
        ?string $since,
        OutputInterface $output,
    ): int {
        $output->writeln(sprintf(
            '<info>CaptainPBX logs</info> %s=%s units=%s files=%d  (Ctrl-C to stop)',
            $resolved['kind'],
            $resolved['id'],
            implode(',', $resolved['units']),
            count($resolved['files']),
        ));

        return $runner->run(
            $catalog->followArgv($resolved['units'], $resolved['files'], $lines, $since),
            true,
        );
    }
}
