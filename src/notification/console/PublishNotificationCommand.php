<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Notification\Console;

use CaptainPbx\CaptainCore\Notification\NotificationCenter;
use CaptainPbx\CaptainCore\Notification\NotificationSeverity;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:notify:publish', description: 'Publish an in-app notification (optional email)')]
final class PublishNotificationCommand extends Command
{
    public function __construct(
        private readonly NotificationCenter $notifications,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('title', InputArgument::REQUIRED)
            ->addArgument('body', InputArgument::REQUIRED)
            ->addOption('severity', null, InputOption::VALUE_REQUIRED, 'info|warning|critical', 'info')
            ->addOption('category', null, InputOption::VALUE_REQUIRED, 'Category', 'system')
            ->addOption('module', null, InputOption::VALUE_REQUIRED, 'Source module id')
            ->addOption('dedupe', null, InputOption::VALUE_REQUIRED, 'Dedupe key')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Also email this address')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'Recipient user ULID (omit = broadcast)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $sev = NotificationSeverity::tryFrom((string) $input->getOption('severity'))
            ?? NotificationSeverity::Info;
        $emailTo = $input->getOption('email');
        $row = $this->notifications->publish(
            title: (string) $input->getArgument('title'),
            body: (string) $input->getArgument('body'),
            severity: $sev,
            category: (string) $input->getOption('category'),
            recipientUserId: $input->getOption('user') !== null ? (string) $input->getOption('user') : null,
            sourceModule: $input->getOption('module') !== null ? (string) $input->getOption('module') : null,
            dedupeKey: $input->getOption('dedupe') !== null ? (string) $input->getOption('dedupe') : null,
            email: is_string($emailTo) && $emailTo !== '',
            emailTo: is_string($emailTo) ? $emailTo : null,
        );
        $output->writeln('Published notification ' . ($row['id'] ?? ''));

        return Command::SUCCESS;
    }
}
