<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Mail\Console;

use CaptainPbx\CaptainCore\Mail\MailSettingsStore;
use CaptainPbx\CaptainCore\Mail\MailTestMessage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'captain:mail:test', description: 'Send a test email via Captain Core mailer')]
final class TestMailCommand extends Command
{
    public function __construct(
        private readonly MailSettingsStore $store,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('to', InputArgument::REQUIRED, 'Recipient email');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $to = (string) $input->getArgument('to');
        $when = gmdate('Y-m-d H:i:s') . ' UTC';
        try {
            $this->store->createMailer()->send(
                $to,
                MailTestMessage::SUBJECT,
                MailTestMessage::textBody('CaptainPBX', $when),
                MailTestMessage::htmlBody('CaptainPBX', $when),
            );
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
        $output->writeln('Sent test mail to ' . $to);

        return Command::SUCCESS;
    }
}
