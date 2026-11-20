<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Console;

use CaptainPbx\CaptainCore\OpenApi\OpenApiAggregator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\KernelInterface;

#[AsCommand(name: 'captain:api:openapi:build', description: 'Merge module OpenAPI fragments into openapi.bundle.json')]
final class OpenApiBuildCommand extends Command
{
    public function __construct(
        private readonly OpenApiAggregator $openapi,
        private readonly KernelInterface $kernel,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('out', null, InputOption::VALUE_REQUIRED, 'Output path', null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $out = $input->getOption('out');
        $path = is_string($out) && $out !== ''
            ? $out
            : dirname($this->kernel->getProjectDir()) . '/var/openapi.bundle.json';
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            $output->writeln('<error>Cannot create ' . $dir . '</error>');

            return Command::FAILURE;
        }
        $bundle = $this->openapi->bundle();
        file_put_contents(
            $path,
            json_encode($bundle, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
        );
        $output->writeln(sprintf(
            'Wrote %s (%d paths, %d modules)',
            $path,
            count($bundle['paths'] ?? []),
            count($this->openapi->fragmentModuleIds()),
        ));

        return Command::SUCCESS;
    }
}
