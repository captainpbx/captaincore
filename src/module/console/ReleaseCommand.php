<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Console;

use CaptainPbx\CaptainCore\Module\Channel\ModulePackager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:modules:release', description: 'Pack a signed module tarball into captainpbx-release (current + previous)')]
final class ReleaseCommand extends Command
{
    public function __construct(
        private readonly ModulePackager $packager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('id', InputArgument::OPTIONAL, 'module.json id (omit with --all)')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Pack every implemented module')
            ->addOption('push', null, InputOption::VALUE_NONE, 'Commit out/ + index and push origin master (raw GitHub URLs)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $all = (bool) $input->getOption('all');
        $id = trim((string) $input->getArgument('id'));
        if (!$all && $id === '') {
            $output->writeln('<error>Pass a module id or --all</error>');

            return Command::FAILURE;
        }
        $rows = $all ? $this->packager->releaseImplemented() : [$this->packager->release($id)];
        foreach ($rows as $row) {
            $output->writeln(sprintf(
                'packed %s %s sha256=%s',
                $row['id'],
                $row['version'],
                $row['sha256'],
            ));
            if (isset($row['url']) && is_string($row['url']) && $row['url'] !== '') {
                $output->writeln('  url ' . $row['url']);
            }
        }
        $output->writeln('index ' . ($rows[0]['index'] ?? ''));
        if ((bool) $input->getOption('push')) {
            return $this->pushRepo($rows, $output);
        }

        return Command::SUCCESS;
    }

    /**
     * Publish files under out/ on master so catalog URLs work:
     * https://raw.githubusercontent.com/captainpbx/captainpbx-release/master/out/{id}-{version}.tar.gz
     *
     * @param list<array<string, mixed>> $rows
     */
    private function pushRepo(array $rows, OutputInterface $output): int
    {
        $index = (string) ($rows[0]['index'] ?? '');
        $repo = $index !== '' ? dirname($index, 3) : '';
        if ($repo === '' || !is_dir($repo . '/.git')) {
            $output->writeln('<error>captainpbx-release is not a git checkout; files stay in the release folder</error>');

            return Command::FAILURE;
        }
        $paths = ['channel/v1/index.json'];
        foreach ($rows as $row) {
            $tarball = (string) ($row['tarball'] ?? '');
            if ($tarball === '') {
                continue;
            }
            foreach ([
                $tarball,
                $tarball . '.sha256',
                $tarball . '.sig',
                dirname($tarball) . '/' . $row['id'] . '-' . $row['version'] . '.CHANGELOG.md',
            ] as $asset) {
                if (is_file($asset)) {
                    $paths[] = substr($asset, strlen($repo) + 1);
                }
            }
        }
        $add = array_merge(['git', '-C', $repo, 'add', '--'], $paths);
        if (!$this->runGit($add, $output)) {
            return Command::FAILURE;
        }
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = $row['id'] . '-' . $row['version'];
        }
        $message = 'Publish ' . implode(', ', array_slice($ids, 0, 8));
        if (count($ids) > 8) {
            $message .= ' (+' . (string) (count($ids) - 8) . ')';
        }
        if (!$this->runGit(['git', '-C', $repo, 'commit', '-m', $message], $output)) {
            $output->writeln('nothing to commit (index already matches)');
        }
        if (!$this->runGit(['git', '-C', $repo, 'push', 'origin', 'HEAD'], $output)) {
            return Command::FAILURE;
        }
        $output->writeln('pushed origin master — catalog URLs are raw.githubusercontent.com/.../out/');

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $cmd
     */
    private function runGit(array $cmd, OutputInterface $output): bool
    {
        $output->writeln(implode(' ', $cmd));
        $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            $output->writeln('<error>unable to run git</error>');

            return false;
        }
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if (is_string($out) && trim($out) !== '') {
            $output->writeln(trim($out));
        }
        if ($code !== 0) {
            if (is_string($err) && trim($err) !== '') {
                $output->writeln('<error>' . trim($err) . '</error>');
            }

            return false;
        }

        return true;
    }
}
